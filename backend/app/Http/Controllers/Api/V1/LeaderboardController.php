<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaderboardRequest;
use App\Http\Resources\LeaderboardEntryResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class LeaderboardController extends Controller
{
    /**
     * Peringkat 50 user teratas (mingguan atau sepanjang waktu) beserta posisi user saat ini.
     */
    public function index(LeaderboardRequest $request): JsonResponse
    {
        $period = $request->period();
        $authUser = $request->user();

        if ($period === 'weekly') {
            $startOfWeek = CarbonImmutable::now('Asia/Jakarta')->startOfWeek()->utc();

            $challengeXp = DB::table('user_challenges')
                ->join('challenges', 'challenges.id', '=', 'user_challenges.challenge_id')
                ->where('user_challenges.status', 'completed')
                ->where('user_challenges.completed_at', '>=', $startOfWeek)
                ->selectRaw('user_challenges.user_id, SUM(challenges.xp_reward) as xp')
                ->groupBy('user_challenges.user_id');

            $scanXp = DB::table('waste_submissions')
                ->where('status', 'confirmed')
                ->where('confirmed_at', '>=', $startOfWeek)
                ->selectRaw('user_id, SUM(xp_awarded) as xp')
                ->groupBy('user_id');

            $rankedUsers = User::with('level')
                ->where('role', 'user')
                ->leftJoinSub($challengeXp, 'cx', 'users.id', '=', 'cx.user_id')
                ->leftJoinSub($scanXp, 'sx', 'users.id', '=', 'sx.user_id')
                ->select('users.*')
                ->selectRaw('(COALESCE(cx.xp, 0) + COALESCE(sx.xp, 0)) as period_xp')
                ->orderByDesc('period_xp')
                ->orderByDesc('users.total_xp')
                ->orderBy('users.id')
                ->get();
        } else {
            $rankedUsers = User::with('level')
                ->where('role', 'user')
                ->select('users.*')
                ->selectRaw('users.total_xp as period_xp')
                ->orderByDesc('period_xp')
                ->orderBy('users.id')
                ->get();
        }

        $myEntry = null;
        $rankedUsers->each(function (User $user, int $index) use ($authUser, &$myEntry) {
            $user->rank = $index + 1;
            if ($authUser && $user->id === $authUser->id) {
                $myEntry = $user;
            }
        });

        $top50 = $rankedUsers->take(50)->values();

        return response()->json([
            'data' => [
                'period'  => $period,
                'entries' => LeaderboardEntryResource::collection($top50)->resolve($request),
                'me'      => $myEntry ? (new LeaderboardEntryResource($myEntry))->resolve($request) : null,
            ],
        ]);
    }
}