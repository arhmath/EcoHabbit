<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChallengeResource;
use App\Models\Challenge;
use App\Models\User;
use App\Models\UserChallenge;
use App\Models\WasteSubmission;
use App\Services\GamificationService;
use App\Services\VisionVerificationService;
use App\Services\WasteStorageService;
use App\Services\YoloDetectionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ChallengeController extends Controller
{
    private const TIMEZONE = 'Asia/Jakarta';

    public function index(Request $request): AnonymousResourceCollection
    {
        $now = now();
        $user = $request->user()->loadMissing('level');
        $nowWib = CarbonImmutable::now(self::TIMEZONE);
        $todayStartUtc = $nowWib->startOfDay()->utc();
        $todayEndUtc = $nowWib->endOfDay()->utc();

        $challenges = Challenge::with([
            'level',
            'userChallenges' => fn ($q) => $q->where('user_id', $user->id),
            'todaySubmissions' => fn ($q) => $q->where('user_id', $user->id)
                ->whereBetween('submitted_at', [$todayStartUtc, $todayEndUtc]),
        ])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_at')->orWhere('start_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('end_at')->orWhere('end_at', '>=', $now))
            ->orderBy('level_id')
            ->orderBy('id')
            ->get();

        return ChallengeResource::collection($challenges);
    }

    public function show(Request $request, Challenge $challenge): JsonResponse
    {
        $now = now();
        if (! $challenge->is_active
            || ($challenge->start_at && $challenge->start_at->gt($now))
            || ($challenge->end_at && $challenge->end_at->lt($now))
        ) {
            return response()->json(['message' => 'Misi tidak ditemukan atau sudah tidak aktif.'], 404);
        }

        $user = $request->user()->loadMissing('level');
        $nowWib = CarbonImmutable::now(self::TIMEZONE);

        $challenge->load([
            'level',
            'userChallenges' => fn ($q) => $q->where('user_id', $user->id),
            'todaySubmissions' => fn ($q) => $q->where('user_id', $user->id)
                ->whereBetween('submitted_at', [$nowWib->startOfDay()->utc(), $nowWib->endOfDay()->utc()]),
        ]);

        return response()->json([
            'data' => new ChallengeResource($challenge),
        ]);
    }

    public function join(Request $request, Challenge $challenge): JsonResponse
    {
        $user = $request->user()->loadMissing('level');
        $now = now();

        if (! $this->isChallengeCurrentlyActive($challenge, $now)) {
            return response()->json(['message' => 'Misi tidak aktif atau sudah berakhir.'], 422);
        }

        $userLevel = (int) ($user->level?->level_number ?? 1);
        $requiredLevel = (int) ($challenge->level?->level_number ?? 1);

        if ($userLevel < $requiredLevel) {
            return response()->json([
                'message' => "Misi ini membutuhkan minimal Level {$requiredLevel}.",
            ], 403);
        }

        $existingJoined = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $challenge->id)
            ->where('status', 'joined')
            ->orderByDesc('id')
            ->first();

        if ($existingJoined) {
            return response()->json([
                'message' => 'Berhasil mengambil misi.',
                'data'    => [
                    'challenge_id' => $challenge->id,
                    'status'       => $existingJoined->status,
                    'progress'     => $existingJoined->progress,
                    'joined_at'    => $existingJoined->joined_at?->toIso8601String(),
                ],
            ], 200);
        }

        if ($this->completedCountInWindow($user->id, $challenge) >= max(1, (int) $challenge->daily_quota)) {
            $latestCompleted = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challenge->id)
                ->orderByDesc('id')
                ->first();

            return response()->json([
                'message' => 'Berhasil mengambil misi.',
                'data'    => [
                    'challenge_id' => $challenge->id,
                    'status'       => $latestCompleted?->status ?? 'completed',
                    'progress'     => $latestCompleted?->progress ?? (int) $challenge->target_count,
                    'joined_at'    => $latestCompleted?->joined_at?->toIso8601String(),
                ],
            ], 200);
        }

        $userChallenge = UserChallenge::create([
            'user_id'      => $user->id,
            'challenge_id' => $challenge->id,
            'progress'     => 0,
            'status'       => 'joined',
            'joined_at'    => $now,
        ]);

        return response()->json([
            'message' => 'Berhasil mengambil misi.',
            'data'    => [
                'challenge_id' => $challenge->id,
                'status'       => $userChallenge->status,
                'progress'     => $userChallenge->progress,
                'joined_at'    => $userChallenge->joined_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function complete(
        Request $request,
        Challenge $challenge,
        GamificationService $gamification,
        WasteStorageService $storage,
        VisionVerificationService $vision
    ): JsonResponse {
        $now = now();
        if (! $this->isChallengeCurrentlyActive($challenge, $now)) {
            return response()->json(['message' => 'Misi tidak aktif atau sudah berakhir.'], 422);
        }

        $verification = $challenge->verification ?? ($challenge->target_waste_class !== null ? 'yolo' : 'none');

        if ($verification === 'yolo' || $challenge->target_waste_class !== null) {
            return response()->json([
                'message' => 'Misi kategori sampah harus diselesaikan melalui fitur Scan Sampah.',
            ], 422);
        }

        $user = $request->user();

        // Pre-validate user_challenges status BEFORE calling external Vision API or uploading to storage.
        $existingUc = UserChallenge::where('user_id', $user->id)
            ->where('challenge_id', $challenge->id)
            ->orderByDesc('id')
            ->first();

        if (! $existingUc) {
            return response()->json(['message' => 'Kamu belum mengambil misi ini.'], 422);
        }

        if ($existingUc->status === 'completed') {
            return response()->json(['message' => 'Misi ini sudah pernah diselesaikan.'], 409);
        }

        if ($existingUc->status === 'expired') {
            return response()->json(['message' => 'Waktu pengerjaan misi sudah habis.'], 422);
        }

        $photoKey = null;

        if ($verification === 'photo') {
            $request->validate([
                'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ]);

            $file = $request->file('photo');
            $check = $vision->verifyHabitPhoto($file, $challenge->title, $challenge->criteria ?: $challenge->description);

            if (! $check['verified']) {
                return response()->json([
                    'message' => $check['reason'],
                    'reason'  => $check['reason'],
                ], 422);
            }

            $photoKey = $storage->storeScanPhoto($file, $user->id, 'challenge-proofs');
        }

        try {
            return DB::transaction(function () use ($user, $challenge, $gamification, $photoKey, $storage) {
                $lockedUser = User::with('level')->whereKey($user->id)->lockForUpdate()->firstOrFail();

                $userChallenge = UserChallenge::where('user_id', $lockedUser->id)
                    ->where('challenge_id', $challenge->id)
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if (! $userChallenge) {
                    $storage->delete($photoKey);

                    return response()->json(['message' => 'Kamu belum mengambil misi ini.'], 422);
                }

                if ($userChallenge->status === 'completed') {
                    $storage->delete($photoKey);

                    return response()->json(['message' => 'Misi ini sudah pernah diselesaikan.'], 409);
                }

                if ($userChallenge->status === 'expired') {
                    $storage->delete($photoKey);

                    return response()->json(['message' => 'Waktu pengerjaan misi sudah habis.'], 422);
                }

                if ($photoKey !== null) {
                    WasteSubmission::create([
                        'user_id'        => $lockedUser->id,
                        'challenge_id'   => $challenge->id,
                        'image_key'      => $photoKey,
                        'status'         => 'confirmed',
                        'xp_awarded'     => 0,
                        'points_awarded' => 0,
                        'submitted_at'   => now(),
                        'confirmed_at'   => now(),
                    ]);
                }

                $userChallenge->progress = max(1, (int) $challenge->target_count);
                $userChallenge->status = 'completed';
                $userChallenge->completed_at = now();
                $userChallenge->save();

                $reward = $gamification->rewardActivity(
                    user: $lockedUser,
                    xp: (int) $challenge->xp_reward,
                    points: (int) $challenge->point_reward,
                    sourceType: 'challenge',
                    sourceId: $challenge->id,
                    deduplicateBySource: false
                );

                return response()->json([
                    'message' => 'Misi selesai! Hadiah berhasil ditambahkan.',
                    'data'    => [
                        'challenge_id' => $challenge->id,
                        'status'       => $userChallenge->status,
                        'completed_at' => $userChallenge->completed_at?->toIso8601String(),
                        'reward'       => $reward,
                    ],
                ]);
            });
        } catch (\Throwable $e) {
            $storage->delete($photoKey);
            throw $e;
        }
    }

    public function submit(
        Request $request,
        Challenge $challenge,
        GamificationService $gamification,
        WasteStorageService $storage,
        VisionVerificationService $vision,
        YoloDetectionService $yolo
    ): JsonResponse {
        $now = now();
        if (! $this->isChallengeCurrentlyActive($challenge, $now)) {
            return response()->json(['message' => 'Misi tidak ditemukan atau sudah tidak aktif.'], 404);
        }

        $user = $request->user()->loadMissing('level');
        $userLevel = (int) ($user->level?->level_number ?? 1);
        $requiredLevel = (int) ($challenge->level?->level_number ?? 1);

        if ($userLevel < $requiredLevel) {
            return response()->json([
                'message' => "Misi ini terbuka di level {$requiredLevel}.",
            ], 403);
        }

        $dailyQuota = max(1, (int) $challenge->daily_quota);
        if ($this->completedCountInWindow($user->id, $challenge) >= $dailyQuota) {
            return response()->json([
                'message' => 'Kuota harian misi ini sudah habis. Coba lagi besok.',
            ], 429);
        }

        $verification = $challenge->verification ?? ($challenge->target_waste_class !== null ? 'yolo' : 'none');
        $photoKey = null;

        if ($verification === 'photo' || $verification === 'yolo') {
            $request->validate([
                'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ]);

            $file = $request->file('photo');

            if ($verification === 'yolo') {
                $detections = $yolo->detect($file);
                $targetClass = $challenge->target_waste_class;
                $targetCount = max(1, (int) $challenge->target_count);
                $matched = 0;
                foreach ($detections as $d) {
                    if ($targetClass === null || $d['waste_class'] === $targetClass) {
                        $matched += max(1, (int) $d['quantity']);
                    }
                }
                $verified = $matched >= $targetCount;
                $reason = $verified
                    ? 'Objek sampah sesuai target misi.'
                    : ($targetClass
                        ? "Terdeteksi {$matched} dari {$targetCount} item {$targetClass} yang dibutuhkan. Ambil ulang dengan objek terlihat jelas."
                        : 'Sampah belum terdeteksi jelas pada foto. Ambil ulang dengan pencahayaan cukup.');
            } else {
                $check = $vision->verifyHabitPhoto($file, $challenge->title, $challenge->criteria ?: $challenge->description);
                $verified = $check['verified'];
                $reason = $check['reason'];
            }

            if (! $verified) {
                $rejectedSub = WasteSubmission::create([
                    'user_id'          => $user->id,
                    'challenge_id'     => $challenge->id,
                    'image_key'        => 'rejected-inline',
                    'status'           => 'rejected',
                    'rejection_reason' => $reason,
                    'xp_awarded'       => 0,
                    'points_awarded'   => 0,
                    'submitted_at'     => now(),
                ]);

                return response()->json([
                    'message' => $reason,
                    'data'    => [
                        'id'               => (int) $rejectedSub->id,
                        'challenge_id'     => (int) $challenge->id,
                        'status'           => 'rejected',
                        'rejection_reason' => $reason,
                        'created_at'       => $rejectedSub->submitted_at?->toIso8601String() ?? now()->toIso8601String(),
                        'result'           => null,
                    ],
                ]);
            }

            $photoKey = $storage->storeScanPhoto($file, $user->id, 'challenge-proofs');
        }

        try {
            $tx = DB::transaction(function () use ($user, $challenge, $gamification, $photoKey, $dailyQuota, $storage) {
                $lockedUser = User::with('level')->whereKey($user->id)->lockForUpdate()->firstOrFail();

                if ($this->completedCountInWindow($lockedUser->id, $challenge) >= $dailyQuota) {
                    $storage->delete($photoKey);

                    return null;
                }

                $now = now();
                $userChallenge = UserChallenge::where('user_id', $lockedUser->id)
                    ->where('challenge_id', $challenge->id)
                    ->where('status', 'joined')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                if (! $userChallenge) {
                    $userChallenge = new UserChallenge([
                        'user_id'      => $lockedUser->id,
                        'challenge_id' => $challenge->id,
                        'joined_at'    => $now,
                    ]);
                }

                $userChallenge->progress = max(1, (int) $challenge->target_count);
                $userChallenge->status = 'completed';
                $userChallenge->completed_at = $now;
                $userChallenge->save();

                $submissionId = (int) $userChallenge->id;
                if ($photoKey !== null) {
                    $ws = WasteSubmission::create([
                        'user_id'        => $lockedUser->id,
                        'challenge_id'   => $challenge->id,
                        'image_key'      => $photoKey,
                        'status'         => 'confirmed',
                        'xp_awarded'     => 0,
                        'points_awarded' => 0,
                        'submitted_at'   => $now,
                        'confirmed_at'   => $now,
                    ]);
                    $submissionId = (int) $ws->id;
                }

                $reward = $gamification->rewardActivity(
                    user: $lockedUser,
                    xp: (int) $challenge->xp_reward,
                    points: (int) $challenge->point_reward,
                    sourceType: 'challenge',
                    sourceId: $challenge->id,
                    deduplicateBySource: false
                );

                return [
                    'id'           => $submissionId,
                    'completed_at' => $now->toIso8601String(),
                    'reward'       => $reward,
                ];
            });
        } catch (\Throwable $e) {
            $storage->delete($photoKey);
            throw $e;
        }

        if ($tx === null) {
            return response()->json([
                'message' => 'Kuota harian misi ini sudah habis. Coba lagi besok.',
            ], 429);
        }

        $reward = $tx['reward'];

        return response()->json([
            'message' => 'Misi terverifikasi.',
            'data'    => [
                'id'               => $tx['id'],
                'challenge_id'     => (int) $challenge->id,
                'status'           => 'verified',
                'rejection_reason' => null,
                'created_at'       => $tx['completed_at'],
                'result'           => [
                    'xp_earned'      => (int) $reward['xp_earned'],
                    'points_earned'  => (int) $reward['points_earned'],
                    'leveled_up'     => (bool) $reward['leveled_up'],
                    'new_level'      => $reward['new_level'],
                    'new_level_name' => $reward['new_level_name'],
                ],
            ],
        ], 201);
    }

    public function showSubmission(Request $request, int $id): JsonResponse
    {
        $userId = $request->user()->id;

        $ws = WasteSubmission::with('challenge')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->whereNotNull('challenge_id')
            ->first();

        if ($ws) {
            $status = $ws->status === 'confirmed' ? 'verified' : ($ws->status === 'rejected' ? 'rejected' : 'pending');

            return response()->json([
                'data' => [
                    'id'               => (int) $ws->id,
                    'challenge_id'     => (int) $ws->challenge_id,
                    'status'           => $status,
                    'rejection_reason' => $ws->rejection_reason,
                    'created_at'       => $ws->submitted_at?->toIso8601String() ?? now()->toIso8601String(),
                    'result'           => $status === 'verified' ? [
                        'xp_earned'      => (int) ($ws->challenge?->xp_reward ?? 0),
                        'points_earned'  => (int) ($ws->challenge?->point_reward ?? 0),
                        'leveled_up'     => false,
                        'new_level'      => null,
                        'new_level_name' => null,
                    ] : null,
                ],
            ]);
        }

        $uc = UserChallenge::with('challenge')
            ->where('id', $id)
            ->where('user_id', $userId)
            ->first();

        if ($uc) {
            $status = $uc->status === 'completed' ? 'verified' : 'pending';

            return response()->json([
                'data' => [
                    'id'               => (int) $uc->id,
                    'challenge_id'     => (int) $uc->challenge_id,
                    'status'           => $status,
                    'rejection_reason' => null,
                    'created_at'       => ($uc->completed_at ?? $uc->joined_at)?->toIso8601String() ?? now()->toIso8601String(),
                    'result'           => $status === 'verified' ? [
                        'xp_earned'      => (int) ($uc->challenge?->xp_reward ?? 0),
                        'points_earned'  => (int) ($uc->challenge?->point_reward ?? 0),
                        'leveled_up'     => false,
                        'new_level'      => null,
                        'new_level_name' => null,
                    ] : null,
                ],
            ]);
        }

        return response()->json(['message' => 'Pengerjaan tidak ditemukan.'], 404);
    }

    private function isChallengeCurrentlyActive(Challenge $challenge, \DateTimeInterface $now): bool
    {
        return $challenge->is_active
            && (! $challenge->start_at || $challenge->start_at->lte($now))
            && (! $challenge->end_at || $challenge->end_at->gte($now));
    }

    private function completedCountInWindow(int $userId, Challenge $challenge): int
    {
        $query = UserChallenge::where('user_id', $userId)
            ->where('challenge_id', $challenge->id)
            ->where('status', 'completed');

        if (! $challenge->is_ad_hoc) {
            $nowWib = CarbonImmutable::now(self::TIMEZONE);
            $query->whereBetween('completed_at', [$nowWib->startOfDay()->utc(), $nowWib->endOfDay()->utc()]);
        }

        return $query->count();
    }
}