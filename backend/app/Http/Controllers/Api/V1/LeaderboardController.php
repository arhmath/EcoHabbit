<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeaderboardRequest;
use App\Http\Resources\LeaderboardEntryResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class LeaderboardController extends Controller
{
    public function index(LeaderboardRequest $request): JsonResponse
    {
        $period = $request->period();
        $authUser = $request->user();

        $baseQuery = $this->rankedQuery($period);

        $top50 = (clone $baseQuery)
            ->orderByDesc('period_xp')
            ->orderByDesc('users.total_xp')
            ->orderBy('users.id')
            ->limit(50)
            ->get();

        $myEntry = null;
        $top50->each(function (User $user, int $index) use ($authUser, &$myEntry) {
            $user->rank = $index + 1;
            if ($authUser && $user->id === $authUser->id) {
                $myEntry = $user;
            }
        });

        if (! $myEntry && $authUser && $authUser->role === 'user' && ($authUser->is_active ?? true)) {
            $meRow = (clone $baseQuery)->where('users.id', $authUser->id)->first();
            if ($meRow) {
                $myXp = (int) $meRow->period_xp;
                $myTotalXp = (int) $meRow->total_xp;
                $aheadCount = DB::query()
                    ->fromSub((clone $baseQuery)->getQuery(), 'lb')
                    ->where(function ($q) use ($myXp, $myTotalXp, $authUser) {
                        $q->where('lb.period_xp', '>', $myXp)
                            ->orWhere(function ($q2) use ($myXp, $myTotalXp) {
                                $q2->where('lb.period_xp', '=', $myXp)
                                    ->where('lb.total_xp', '>', $myTotalXp);
                            })
                            ->orWhere(function ($q3) use ($myXp, $myTotalXp, $authUser) {
                                $q3->where('lb.period_xp', '=', $myXp)
                                    ->where('lb.total_xp', '=', $myTotalXp)
                                    ->where('lb.id', '<', $authUser->id);
                            });
                    })
                    ->count();

                $meRow->rank = $aheadCount + 1;
                $myEntry = $meRow;
            }
        }

        $entries = LeaderboardEntryResource::collection($top50)->resolve($request);
        $meResolved = $myEntry ? (new LeaderboardEntryResource($myEntry))->resolve($request) : null;

        return response()->json([
            'data' => [
                'period'  => $period,
                'entries' => $entries,
                'rows'    => $entries,
                'me'      => $meResolved,
            ],
        ]);
    }

    private function rankedQuery(string $period): Builder
    {
        $query = User::with('level')
            ->where('users.role', 'user')
            ->where('users.is_active', true);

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
                ->whereNull('challenge_id')
                ->where('confirmed_at', '>=', $startOfWeek)
                ->selectRaw('user_id, SUM(xp_awarded) as xp')
                ->groupBy('user_id');

            return $query
                ->leftJoinSub($challengeXp, 'cx', 'users.id', '=', 'cx.user_id')
                ->leftJoinSub($scanXp, 'sx', 'users.id', '=', 'sx.user_id')
                ->select('users.*')
                ->selectRaw('(COALESCE(cx.xp, 0) + COALESCE(sx.xp, 0)) as period_xp');
        }

        return $query
            ->select('users.*')
            ->selectRaw('users.total_xp as period_xp');
    }
}