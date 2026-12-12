<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\UserChallenge;
use App\Models\WasteDetection;
use App\Models\WasteSubmission;
use App\Services\GamificationService;
use App\Services\WasteStorageService;
use App\Services\YoloDetectionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WasteScanController extends Controller
{
    private const TIMEZONE = 'Asia/Jakarta';
    private const XP_PER_ITEM = 10;
    private const POINTS_PER_ITEM = 5;
    private const DAILY_BONUS_XP = 25;
    private const DAILY_BONUS_POINTS = 15;

    /**
     * Unggah foto scan ke S3, deteksi objek via FastAPI YOLO, dan simpan sebagai pending submission.
     */
    public function store(
        Request $request,
        WasteStorageService $storage,
        YoloDetectionService $yolo
    ): JsonResponse {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $request->user();
        $file = $request->file('image');

        $imageKey = $storage->storeScanPhoto($file, $user->id, 'waste-scans');
        $detections = $yolo->detect($file);

        $submission = DB::transaction(function () use ($user, $imageKey, $detections) {
            $submission = WasteSubmission::create([
                'user_id'      => $user->id,
                'challenge_id' => null,
                'image_key'    => $imageKey,
                'status'       => 'pending',
                'submitted_at' => now(),
            ]);

            foreach ($detections as $item) {
                WasteDetection::create([
                    'submission_id' => $submission->id,
                    'waste_class'   => $item['waste_class'],
                    'quantity'      => $item['quantity'],
                    'confidence'    => $item['confidence'],
                    'is_corrected'  => false,
                ]);
            }

            return $submission;
        });

        return response()->json([
            'message' => 'Deteksi scan berhasil.',
            'data'    => [
                'submission_id' => $submission->id,
                'image_url'     => $storage->url($imageKey),
                'detections'    => $detections,
            ],
        ], 201);
    }

    /**
     * Konfirmasi hasil scan (dengan koreksi opsional), cairkan XP/poin, dan sinkronkan progres misi YOLO.
     */
    public function confirm(
        Request $request,
        WasteSubmission $submission,
        GamificationService $gamification,
        WasteStorageService $storage
    ): JsonResponse {
        $user = $request->user();

        if ($submission->user_id !== $user->id) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        if ($submission->status !== 'pending') {
            return response()->json(['message' => 'Scan ini sudah dikonfirmasi sebelumnya.'], 409);
        }

        $validated = $request->validate([
            'items'                => ['required', 'array', 'min:1'],
            'items.*.waste_class'  => ['required', Rule::in(YoloDetectionService::WASTE_CLASSES)],
            'items.*.quantity'     => ['required', 'integer', 'min:1', 'max:100'],
            'items.*.is_corrected' => ['nullable', 'boolean'],
        ]);

        $items = $validated['items'];

        $result = DB::transaction(function () use ($user, $submission, $items, $gamification) {
            $lockedSubmission = WasteSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();

            if ($lockedSubmission->status !== 'pending') {
                return null;
            }

            $existing = $lockedSubmission->detections()->get();
            $existingSignature = $existing
                ->map(fn ($d) => $d->waste_class . ':' . $d->quantity)
                ->sort()
                ->values()
                ->all();
            $incomingSignature = collect($items)
                ->map(fn ($d) => $d['waste_class'] . ':' . $d['quantity'])
                ->sort()
                ->values()
                ->all();
            $listChanged = $existingSignature !== $incomingSignature;
            $oldConfidences = $existing->groupBy('waste_class')->map->avg('confidence');

            $lockedSubmission->detections()->delete();

            $totalItems = 0;
            $qtyByClass = [];

            foreach ($items as $item) {
                $qty = (int) $item['quantity'];
                $class = $item['waste_class'];
                $corrected = (bool) ($item['is_corrected'] ?? $listChanged);

                WasteDetection::create([
                    'submission_id' => $lockedSubmission->id,
                    'waste_class'   => $class,
                    'quantity'      => $qty,
                    'confidence'    => $corrected ? null : (isset($oldConfidences[$class]) ? round((float) $oldConfidences[$class], 4) : null),
                    'is_corrected'  => $corrected,
                ]);

                $totalItems += $qty;
                $qtyByClass[$class] = ($qtyByClass[$class] ?? 0) + $qty;
            }

            // Cek bonus scan pertama hari ini (WIB)
            $nowWib = CarbonImmutable::now(self::TIMEZONE);
            $startUtc = $nowWib->startOfDay()->utc();
            $endUtc = $nowWib->endOfDay()->utc();

            $alreadyScannedToday = WasteSubmission::where('user_id', $user->id)
                ->where('status', 'confirmed')
                ->whereBetween('confirmed_at', [$startUtc, $endUtc])
                ->exists();

            $dailyBonus = ! $alreadyScannedToday;
            $xpAwarded = ($totalItems * self::XP_PER_ITEM) + ($dailyBonus ? self::DAILY_BONUS_XP : 0);
            $pointsAwarded = ($totalItems * self::POINTS_PER_ITEM) + ($dailyBonus ? self::DAILY_BONUS_POINTS : 0);

            $lockedSubmission->status = 'confirmed';
            $lockedSubmission->confirmed_at = now();
            $lockedSubmission->xp_awarded = $xpAwarded;
            $lockedSubmission->points_awarded = $pointsAwarded;
            $lockedSubmission->save();

            $reward = $gamification->rewardActivity(
                user: $user,
                xp: $xpAwarded,
                points: $pointsAwarded,
                sourceType: 'waste_scan',
                sourceId: $lockedSubmission->id
            );

            // Sinkronkan progres seluruh UserChallenge bertipe YOLO yang sedang diikuti
            $now = now();
            $joinedYoloChallenges = UserChallenge::with('challenge')
                ->where('user_id', $user->id)
                ->where('status', 'joined')
                ->whereHas('challenge', function ($q) use ($now) {
                    $q->where('is_active', true)
                        ->where(function ($sub) {
                            $sub->where('verification', 'yolo')
                                ->orWhereNotNull('target_waste_class');
                        })
                        ->where(fn ($sub) => $sub->whereNull('start_at')->orWhere('start_at', '<=', $now))
                        ->where(fn ($sub) => $sub->whereNull('end_at')->orWhere('end_at', '>=', $now));
                })
                ->lockForUpdate()
                ->get();

            $completedChallenges = [];
            foreach ($joinedYoloChallenges as $userChallenge) {
                $challenge = $userChallenge->challenge;
                if (! $challenge) {
                    continue;
                }

                $matchedQty = $challenge->target_waste_class
                    ? ($qtyByClass[$challenge->target_waste_class] ?? 0)
                    : $totalItems;

                if ($matchedQty <= 0) {
                    continue;
                }

                $userChallenge->progress = min($challenge->target_count, $userChallenge->progress + $matchedQty);

                if ($userChallenge->progress >= $challenge->target_count) {
                    $userChallenge->status = 'completed';
                    $userChallenge->completed_at = $now;

                    $challengeReward = $gamification->rewardActivity(
                        user: $user,
                        xp: $challenge->xp_reward,
                        points: $challenge->point_reward,
                        sourceType: 'challenge',
                        sourceId: $challenge->id
                    );

                    $completedChallenges[] = [
                        'challenge_id' => $challenge->id,
                        'title'        => $challenge->title,
                        'reward'       => $challengeReward,
                    ];
                }

                $userChallenge->save();
            }

            return [
                'submission'           => $lockedSubmission,
                'total_items'          => $totalItems,
                'qty_by_class'         => $qtyByClass,
                'daily_bonus'          => $dailyBonus,
                'reward'               => $reward,
                'completed_challenges' => $completedChallenges,
            ];
        });

        if ($result === null) {
            return response()->json(['message' => 'Scan ini sudah dikonfirmasi sebelumnya.'], 409);
        }

        $formattedItems = [];
        foreach ($result['qty_by_class'] as $category => $quantity) {
            $formattedItems[] = [
                'category'       => $category,
                'quantity'       => $quantity,
                'avg_confidence' => 1.0,
            ];
        }

        return response()->json([
            'message' => 'Scan berhasil dikonfirmasi.',
            'data'    => [
                'id'                   => $result['submission']->id,
                'image_url'            => $storage->url($result['submission']->image_key),
                'created_at'           => $result['submission']->confirmed_at?->toIso8601String(),
                'total_items'          => $result['total_items'],
                'xp_earned'            => $result['submission']->xp_awarded,
                'points_earned'        => $result['submission']->points_awarded,
                'daily_bonus'          => $result['daily_bonus'],
                'items'                => $formattedItems,
                'reward'               => $result['reward'],
                'completed_challenges' => $result['completed_challenges'],
            ],
        ]);
    }
}
