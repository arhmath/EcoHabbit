<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\User;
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
    private const MAX_TOTAL_ITEMS_PER_SCAN = 50;

    public function categories(): JsonResponse
    {
        return response()->json([
            'data' => [
                ['code' => 'kertas', 'name' => 'Kertas', 'kind' => 'anorganik', 'points_per_item' => self::POINTS_PER_ITEM, 'tip' => 'Pisahkan dari kertas basah atau berminyak, lalu rapikan agar mudah didaur ulang.'],
                ['code' => 'plastik', 'name' => 'Plastik', 'kind' => 'anorganik', 'points_per_item' => self::POINTS_PER_ITEM, 'tip' => 'Bilas sisa makanan dan keringkan sebelum dimasukkan ke bank sampah.'],
                ['code' => 'kaca', 'name' => 'Kaca', 'kind' => 'anorganik', 'points_per_item' => self::POINTS_PER_ITEM, 'tip' => 'Bungkus pecahan dengan kertas tebal dan beri tanda agar aman dibawa petugas.'],
                ['code' => 'kardus', 'name' => 'Kardus', 'kind' => 'anorganik', 'points_per_item' => self::POINTS_PER_ITEM, 'tip' => 'Lipat rata supaya hemat tempat dan jaga tetap kering.'],
                ['code' => 'organik', 'name' => 'Organik', 'kind' => 'organik', 'points_per_item' => self::POINTS_PER_ITEM, 'tip' => 'Jadikan kompos atau pisahkan dari sampah anorganik agar tidak membusuk bersamaan.'],
                ['code' => 'lainnya', 'name' => 'Lainnya', 'kind' => 'anorganik', 'points_per_item' => self::POINTS_PER_ITEM, 'tip' => 'Cek apakah ada drop point khusus, misalnya untuk baterai atau elektronik.'],
            ],
        ]);
    }

    public function detectLive(Request $request, YoloDetectionService $yolo): JsonResponse
    {
        $request->validate([
            'frame' => ['required_without_all:photo,image', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $file = $request->file('frame') ?? $request->file('photo') ?? $request->file('image');
        $detections = $yolo->detect($file);

        $liveBoxes = [];
        foreach ($detections as $d) {
            if (! is_array($d['box']) || count($d['box']) !== 4) {
                continue;
            }
            $liveBoxes[] = [
                'category'   => $d['waste_class'],
                'confidence' => (float) $d['confidence'],
                'box'        => $d['box'],
            ];
        }

        return response()->json(['data' => $liveBoxes]);
    }

    public function storeLog(
        Request $request,
        WasteStorageService $storage,
        YoloDetectionService $yolo,
        GamificationService $gamification
    ): JsonResponse {
        $request->validate([
            'photo' => ['required_without:image', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $request->user();
        $file = $request->file('photo') ?? $request->file('image');

        $detections = $yolo->detect($file);

        $grouped = [];
        foreach ($detections as $item) {
            $cls = $item['waste_class'];
            $qty = max(1, (int) $item['quantity']);
            if (! isset($grouped[$cls])) {
                $grouped[$cls] = ['quantity' => 0, 'conf_sum' => 0.0, 'conf_weight' => 0];
            }
            $grouped[$cls]['quantity'] += $qty;
            $grouped[$cls]['conf_sum'] += ((float) $item['confidence']) * $qty;
            $grouped[$cls]['conf_weight'] += $qty;
        }

        $totalItems = 0;
        $qtyByClass = [];
        $itemsPayload = [];
        foreach ($grouped as $cls => $agg) {
            $qty = min(self::MAX_TOTAL_ITEMS_PER_SCAN - $totalItems, $agg['quantity']);
            if ($qty <= 0) {
                break;
            }
            $avgConf = $agg['conf_weight'] > 0 ? round($agg['conf_sum'] / $agg['conf_weight'], 4) : 0.0;
            $totalItems += $qty;
            $qtyByClass[$cls] = $qty;
            $itemsPayload[] = [
                'category'       => $cls,
                'quantity'       => $qty,
                'avg_confidence' => $avgConf,
            ];
        }

        $imageKey = $storage->storeScanPhoto($file, $user->id, 'waste-scans');

        try {
            $tx = DB::transaction(function () use ($user, $imageKey, $itemsPayload, $totalItems, $qtyByClass, $gamification) {
                // Lock user row first to maintain consistent global lock order (users -> streaks -> waste_submissions -> user_challenges).
                $lockedUser = User::with('level')->whereKey($user->id)->lockForUpdate()->firstOrFail();

                $dailyBonus = false;
                $xpAwarded = 0;
                $pointsAwarded = 0;

                if ($totalItems > 0) {
                    $nowWib = CarbonImmutable::now(self::TIMEZONE);
                    $alreadyScannedToday = WasteSubmission::where('user_id', $lockedUser->id)
                        ->where('status', 'confirmed')
                        ->whereNull('challenge_id')
                        ->where('xp_awarded', '>', 0)
                        ->whereBetween('confirmed_at', [$nowWib->startOfDay()->utc(), $nowWib->endOfDay()->utc()])
                        ->exists();

                    $dailyBonus = ! $alreadyScannedToday;
                    $xpAwarded = ($totalItems * self::XP_PER_ITEM) + ($dailyBonus ? self::DAILY_BONUS_XP : 0);
                    $pointsAwarded = ($totalItems * self::POINTS_PER_ITEM) + ($dailyBonus ? self::DAILY_BONUS_POINTS : 0);
                }

                $now = now();
                $submission = WasteSubmission::create([
                    'user_id'        => $lockedUser->id,
                    'challenge_id'   => null,
                    'image_key'      => $imageKey,
                    'status'         => 'confirmed',
                    'xp_awarded'     => $xpAwarded,
                    'points_awarded' => $pointsAwarded,
                    'submitted_at'   => $now,
                    'confirmed_at'   => $now,
                ]);

                foreach ($itemsPayload as $it) {
                    WasteDetection::create([
                        'submission_id' => $submission->id,
                        'waste_class'   => $it['category'],
                        'quantity'      => $it['quantity'],
                        'confidence'    => $it['avg_confidence'],
                        'is_corrected'  => false,
                    ]);
                }

                if ($totalItems > 0) {
                    $gamification->rewardActivity(
                        user: $lockedUser,
                        xp: $xpAwarded,
                        points: $pointsAwarded,
                        sourceType: 'waste_scan',
                        sourceId: $submission->id
                    );

                    $this->progressYoloChallenges($lockedUser, $qtyByClass, $totalItems, $gamification, autoJoinEligible: true);
                }

                return [
                    'submission'  => $submission,
                    'daily_bonus' => $dailyBonus,
                ];
            });
        } catch (\Throwable $e) {
            $storage->delete($imageKey);
            throw $e;
        }

        $sub = $tx['submission'];

        return response()->json([
            'message' => 'Scan sampah berhasil dicatat.',
            'data'    => [
                'id'            => (int) $sub->id,
                'image_url'     => $storage->url($sub->image_key),
                'created_at'    => $sub->confirmed_at?->toIso8601String() ?? now()->toIso8601String(),
                'total_items'   => $totalItems,
                'xp_earned'     => (int) $sub->xp_awarded,
                'points_earned' => (int) $sub->points_awarded,
                'items'         => $itemsPayload,
                'daily_bonus'   => $tx['daily_bonus'],
            ],
        ], 201);
    }

    public function indexLogs(Request $request, WasteStorageService $storage): JsonResponse
    {
        $paginator = WasteSubmission::with('detections')
            ->where('user_id', $request->user()->id)
            ->where('status', 'confirmed')
            ->whereNull('challenge_id')
            ->orderByDesc('confirmed_at')
            ->paginate(6);

        $items = collect($paginator->items())
            ->map(fn (WasteSubmission $s) => $this->formatWasteLog($s, $storage))
            ->values()
            ->all();

        return response()->json([
            'data' => $items,
            'meta' => [
                'page'     => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total'    => $paginator->total(),
            ],
        ]);
    }

    public function showLog(Request $request, WasteSubmission $submission, WasteStorageService $storage): JsonResponse
    {
        if ($submission->user_id !== $request->user()->id || $submission->challenge_id !== null) {
            return response()->json(['message' => 'Riwayat scan tidak ditemukan.'], 404);
        }

        $submission->load('detections');

        return response()->json([
            'data' => $this->formatWasteLog($submission, $storage),
        ]);
    }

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

        // Run YOLO before uploading so an unavailable ML service leaves no orphan files in storage.
        $detections = $yolo->detect($file);
        $imageKey = $storage->storeScanPhoto($file, $user->id, 'waste-scans');

        try {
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
        } catch (\Throwable $e) {
            $storage->delete($imageKey);
            throw $e;
        }

        return response()->json([
            'message' => 'Deteksi scan berhasil.',
            'data'    => [
                'submission_id' => $submission->id,
                'image_url'     => $storage->url($imageKey),
                'detections'    => $detections,
            ],
        ], 201);
    }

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
            'items'                => ['required', 'array', 'min:1', 'max:6'],
            'items.*.waste_class'  => ['required', 'distinct', Rule::in(YoloDetectionService::WASTE_CLASSES)],
            'items.*.quantity'     => ['required', 'integer', 'min:1', 'max:25'],
            'items.*.is_corrected' => ['nullable', 'boolean'],
        ]);

        $items = $validated['items'];
        $requestedTotal = array_sum(array_map(static fn (array $i) => (int) $i['quantity'], $items));
        if ($requestedTotal > self::MAX_TOTAL_ITEMS_PER_SCAN) {
            return response()->json([
                'message' => 'Jumlah total item per scan melebihi batas wajar (' . self::MAX_TOTAL_ITEMS_PER_SCAN . ' item).',
                'errors'  => ['items' => ['Maksimal ' . self::MAX_TOTAL_ITEMS_PER_SCAN . ' item dalam satu kali scan.']],
            ], 422);
        }

        $result = DB::transaction(function () use ($user, $submission, $items, $gamification) {
            $lockedUser = User::with('level')->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $lockedSubmission = WasteSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();

            if ($lockedSubmission->status !== 'pending') {
                return null;
            }

            $existing = $lockedSubmission->detections()->get();
            $existingGrouped = $existing->groupBy('waste_class');

            $existingSignature = $existingGrouped
                ->map(fn ($rows, $cls) => $cls . ':' . $rows->sum('quantity'))
                ->sort()
                ->values()
                ->all();
            $incomingSignature = collect($items)
                ->map(fn ($d) => $d['waste_class'] . ':' . (int) $d['quantity'])
                ->sort()
                ->values()
                ->all();

            $listChanged = $existingSignature !== $incomingSignature;
            $oldConfidences = $existingGrouped->map(fn ($rows) => round((float) $rows->avg('confidence'), 4));

            $lockedSubmission->detections()->delete();

            $totalItems = 0;
            $qtyByClass = [];
            $confByClass = [];

            foreach ($items as $item) {
                $qty = (int) $item['quantity'];
                $class = $item['waste_class'];
                $classChanged = ! isset($existingGrouped[$class]) || (int) $existingGrouped[$class]->sum('quantity') !== $qty;
                $corrected = (bool) ($item['is_corrected'] ?? ($listChanged && $classChanged));
                $confidence = $corrected ? null : ($oldConfidences[$class] ?? null);

                WasteDetection::create([
                    'submission_id' => $lockedSubmission->id,
                    'waste_class'   => $class,
                    'quantity'      => $qty,
                    'confidence'    => $confidence,
                    'is_corrected'  => $corrected,
                ]);

                $totalItems += $qty;
                $qtyByClass[$class] = ($qtyByClass[$class] ?? 0) + $qty;
                $confByClass[$class] = $confidence ?? 1.0;
            }

            $nowWib = CarbonImmutable::now(self::TIMEZONE);
            $startUtc = $nowWib->startOfDay()->utc();
            $endUtc = $nowWib->endOfDay()->utc();

            $alreadyScannedToday = WasteSubmission::where('user_id', $lockedUser->id)
                ->where('status', 'confirmed')
                ->whereNull('challenge_id')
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
                user: $lockedUser,
                xp: $xpAwarded,
                points: $pointsAwarded,
                sourceType: 'waste_scan',
                sourceId: $lockedSubmission->id
            );

            $completedChallenges = $this->progressYoloChallenges($lockedUser, $qtyByClass, $totalItems, $gamification, autoJoinEligible: false);

            return [
                'submission'           => $lockedSubmission,
                'total_items'          => $totalItems,
                'qty_by_class'         => $qtyByClass,
                'conf_by_class'        => $confByClass,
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
                'avg_confidence' => (float) ($result['conf_by_class'][$category] ?? 1.0),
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

    /**
     * @param array<string, int> $qtyByClass
     * @return list<array{challenge_id: int, title: string, reward: array<string, mixed>}>
     */
    private function progressYoloChallenges(
        User $user,
        array $qtyByClass,
        int $totalItems,
        GamificationService $gamification,
        bool $autoJoinEligible
    ): array {
        $now = now();
        $nowWib = CarbonImmutable::now(self::TIMEZONE);
        $todayStartUtc = $nowWib->startOfDay()->utc();
        $todayEndUtc = $nowWib->endOfDay()->utc();

        if ($autoJoinEligible) {
            $userLevel = (int) ($user->level?->level_number ?? 1);
            $eligibleChallenges = Challenge::with('level')
                ->where('is_active', true)
                ->where(function ($sub) {
                    $sub->where('verification', 'yolo')
                        ->orWhereNotNull('target_waste_class');
                })
                ->where(fn ($sub) => $sub->whereNull('start_at')->orWhere('start_at', '<=', $now))
                ->where(fn ($sub) => $sub->whereNull('end_at')->orWhere('end_at', '>=', $now))
                ->get()
                ->filter(fn (Challenge $c) => ((int) ($c->level?->level_number ?? 1)) <= $userLevel);

            foreach ($eligibleChallenges as $challenge) {
                $hasActiveJoin = UserChallenge::where('user_id', $user->id)
                    ->where('challenge_id', $challenge->id)
                    ->where('status', 'joined')
                    ->exists();

                if ($hasActiveJoin) {
                    continue;
                }

                $completedCount = $challenge->is_ad_hoc
                    ? UserChallenge::where('user_id', $user->id)->where('challenge_id', $challenge->id)->where('status', 'completed')->count()
                    : UserChallenge::where('user_id', $user->id)->where('challenge_id', $challenge->id)->where('status', 'completed')->whereBetween('completed_at', [$todayStartUtc, $todayEndUtc])->count();

                if ($completedCount < max(1, (int) $challenge->daily_quota)) {
                    UserChallenge::create([
                        'user_id'      => $user->id,
                        'challenge_id' => $challenge->id,
                        'progress'     => 0,
                        'status'       => 'joined',
                        'joined_at'    => $now,
                    ]);
                }
            }
        }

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

            $targetCount = max(1, (int) $challenge->target_count);
            $userChallenge->progress = min($targetCount, $userChallenge->progress + $matchedQty);

            if ($userChallenge->progress >= $targetCount) {
                $userChallenge->status = 'completed';
                $userChallenge->completed_at = $now;

                $challengeReward = $gamification->rewardActivity(
                    user: $user,
                    xp: (int) $challenge->xp_reward,
                    points: (int) $challenge->point_reward,
                    sourceType: 'challenge',
                    sourceId: $challenge->id,
                    deduplicateBySource: false
                );

                $completedChallenges[] = [
                    'challenge_id' => $challenge->id,
                    'title'        => $challenge->title,
                    'reward'       => $challengeReward,
                ];
            }

            $userChallenge->save();
        }

        return $completedChallenges;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatWasteLog(WasteSubmission $submission, WasteStorageService $storage): array
    {
        $items = $submission->detections
            ->groupBy('waste_class')
            ->map(fn ($rows, $cls) => [
                'category'       => $cls,
                'quantity'       => (int) $rows->sum('quantity'),
                'avg_confidence' => round((float) ($rows->avg('confidence') ?? 1.0), 4),
            ])
            ->values()
            ->all();

        $totalItems = (int) $submission->detections->sum('quantity');

        return [
            'id'            => (int) $submission->id,
            'image_url'     => $storage->url($submission->image_key),
            'created_at'    => $submission->confirmed_at?->toIso8601String() ?? $submission->submitted_at?->toIso8601String() ?? now()->toIso8601String(),
            'total_items'   => $totalItems,
            'xp_earned'     => (int) $submission->xp_awarded,
            'points_earned' => (int) $submission->points_awarded,
            'items'         => $items,
        ];
    }
}
