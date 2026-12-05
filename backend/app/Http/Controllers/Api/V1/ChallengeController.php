<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ChallengeResource;
use App\Models\Challenge;
use App\Models\UserChallenge;
use App\Services\GamificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class ChallengeController extends Controller
{
    /**
     * Daftar misi aktif beserta progres user yang sedang login.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $now = now();
        $userId = $request->user()->id;

        $challenges = Challenge::with([
            'level',
            // Eager load khusus milik user ini agar tidak terjadi N+1 query
            'userChallenges' => fn ($q) => $q->where('user_id', $userId),
        ])
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_at')->orWhere('start_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('end_at')->orWhere('end_at', '>=', $now))
            ->orderBy('level_id')
            ->orderBy('id')
            ->get();

        return ChallengeResource::collection($challenges);
    }

    /**
     * Mengambil (join) sebuah misi aktif.
     */
    public function join(Request $request, Challenge $challenge): JsonResponse
    {
        $user = $request->user()->loadMissing('level');
        $now = now();

        if (! $challenge->is_active
            || ($challenge->start_at && $challenge->start_at->gt($now))
            || ($challenge->end_at && $challenge->end_at->lt($now))
        ) {
            return response()->json(['message' => 'Misi tidak aktif atau sudah berakhir.'], 422);
        }

        $userLevel = $user->level?->level_number ?? 1;
        $requiredLevel = $challenge->level?->level_number ?? 1;

        if ($userLevel < $requiredLevel) {
            return response()->json([
                'message' => "Misi ini membutuhkan minimal Level {$requiredLevel}.",
            ], 403);
        }

        $userChallenge = UserChallenge::firstOrCreate(
            [
                'user_id'      => $user->id,
                'challenge_id' => $challenge->id,
            ],
            [
                'progress'  => 0,
                'status'    => 'joined',
                'joined_at' => $now,
            ]
        );

        return response()->json([
            'message' => 'Berhasil mengambil misi.',
            'data'    => [
                'challenge_id' => $challenge->id,
                'status'       => $userChallenge->status,
                'progress'     => $userChallenge->progress,
                'joined_at'    => $userChallenge->joined_at?->toIso8601String(),
            ],
        ], $userChallenge->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Menyelesaikan misi kebiasaan umum (non-scan sampah) dan mengklaim reward.
     */
    public function complete(
        Request $request,
        Challenge $challenge,
        GamificationService $gamification
    ): JsonResponse {
        if ($challenge->target_waste_class !== null) {
            return response()->json([
                'message' => 'Misi kategori sampah harus diselesaikan melalui fitur Scan Sampah.',
            ], 422);
        }

        $user = $request->user();

        return DB::transaction(function () use ($user, $challenge, $gamification) {
            $userChallenge = UserChallenge::where('user_id', $user->id)
                ->where('challenge_id', $challenge->id)
                ->lockForUpdate()
                ->first();

            if (! $userChallenge) {
                return response()->json(['message' => 'Kamu belum mengambil misi ini.'], 422);
            }

            if ($userChallenge->status === 'completed') {
                return response()->json(['message' => 'Misi ini sudah pernah diselesaikan.'], 409);
            }

            if ($userChallenge->status === 'expired') {
                return response()->json(['message' => 'Waktu pengerjaan misi sudah habis.'], 422);
            }

            $userChallenge->progress = $challenge->target_count;
            $userChallenge->status = 'completed';
            $userChallenge->completed_at = now();
            $userChallenge->save();

            // Panggil mesin utama gamifikasi untuk menambah XP, Level, Poin, & Streak
            $reward = $gamification->rewardActivity(
                user: $user,
                xp: $challenge->xp_reward,
                points: $challenge->point_reward,
                sourceType: 'challenge',
                sourceId: $challenge->id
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
    }
}