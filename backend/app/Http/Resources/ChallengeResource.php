<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChallengeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $userLevel = (int) ($user?->level?->level_number ?? 1);
        $requiredLevel = (int) ($this->level?->level_number ?? 1);
        $locked = $user !== null && $user->role === 'user' && $requiredLevel > $userLevel;

        $dailyQuota = max(1, (int) ($this->daily_quota ?? 1));
        $isAdHoc = (bool) $this->is_ad_hoc;

        $userChallenges = $this->relationLoaded('userChallenges')
            ? $this->userChallenges->sortByDesc('id')->values()
            : collect();

        $latestUserChallenge = $userChallenges->first();

        $nowWib = CarbonImmutable::now('Asia/Jakarta');
        $startUtc = $nowWib->startOfDay()->utc();
        $endUtc = $nowWib->endOfDay()->utc();

        $completedInWindow = $isAdHoc
            ? $userChallenges->where('status', 'completed')->count()
            : $userChallenges->filter(function ($uc) use ($startUtc, $endUtc) {
                return $uc->status === 'completed'
                    && $uc->completed_at !== null
                    && $uc->completed_at->between($startUtc, $endUtc);
            })->count();

        $quotaLeft = max(0, $dailyQuota - $completedInWindow);

        $latestSubmissionToday = $this->relationLoaded('todaySubmissions')
            ? $this->todaySubmissions->sortByDesc('id')->first()
            : null;

        $todayStatus = null;
        $rejectionReason = null;
        if ($completedInWindow > 0) {
            $todayStatus = 'verified';
        } elseif ($latestSubmissionToday && $latestSubmissionToday->status === 'rejected') {
            $todayStatus = 'rejected';
            $rejectionReason = $latestSubmissionToday->rejection_reason;
        }

        $verification = $this->verification ?? ($this->target_waste_class !== null ? 'yolo' : 'none');

        return [
            'id'                 => (int) $this->id,
            'title'              => $this->title,
            'description'        => $this->description ?? '',
            'criteria'           => $this->criteria ?? '',
            'category'           => $this->category ?? 'Umum',
            'type'               => $isAdHoc ? 'dynamic' : 'daily',
            'required_level'     => $requiredLevel,
            'level_required'     => $requiredLevel,
            'verification'       => $verification,
            'daily_quota'        => $dailyQuota,
            'target_waste_class' => $this->target_waste_class,
            'target_count'       => (int) ($this->target_count ?? 1),
            'xp_reward'          => (int) $this->xp_reward,
            'point_reward'       => (int) $this->point_reward,
            'points_reward'      => (int) $this->point_reward,
            'is_ad_hoc'          => $isAdHoc,
            'is_active'          => (bool) $this->is_active,
            'start_at'           => $this->start_at?->toIso8601String(),
            'end_at'             => $this->end_at?->toIso8601String(),
            'starts_at'          => $this->start_at?->toIso8601String(),
            'ends_at'            => $this->end_at?->toIso8601String(),
            'locked'             => $locked,
            'unlock_xp'          => $locked ? (int) ($this->level?->min_xp ?? 0) : null,
            'today_status'       => $todayStatus,
            'rejection_reason'   => $rejectionReason,
            'quota_left'         => $quotaLeft,
            'user_progress'      => $latestUserChallenge ? [
                'status'       => $latestUserChallenge->status,
                'progress'     => (int) $latestUserChallenge->progress,
                'joined_at'    => $latestUserChallenge->joined_at?->toIso8601String(),
                'completed_at' => $latestUserChallenge->completed_at?->toIso8601String(),
            ] : null,
        ];
    }
}