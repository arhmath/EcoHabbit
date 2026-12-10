<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChallengeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Ambil relasi userChallenges yang sudah di-eager-load khusus untuk user login
        $userChallenge = $this->relationLoaded('userChallenges') ? $this->userChallenges->first() : null;

        $requiredLevel = $this->level?->level_number ?? 1;

        return [
            'id'                 => $this->id,
            'title'              => $this->title,
            'description'        => $this->description ?? '',
            'criteria'           => $this->criteria ?? '',
            'category'           => $this->category ?? 'Umum',
            'type'               => $this->is_ad_hoc ? 'dynamic' : 'daily',
            'required_level'     => $requiredLevel,
            'level_required'     => $requiredLevel,
            'verification'       => $this->verification ?? ($this->target_waste_class ? 'yolo' : 'photo'),
            'daily_quota'        => (int) ($this->daily_quota ?? 1),
            'target_waste_class' => $this->target_waste_class,
            'target_count'       => (int) ($this->target_count ?? 1),
            'xp_reward'          => (int) $this->xp_reward,
            'point_reward'       => (int) $this->point_reward,
            'points_reward'      => (int) $this->point_reward,
            'is_ad_hoc'          => (bool) $this->is_ad_hoc,
            'is_active'          => (bool) $this->is_active,
            'start_at'           => $this->start_at?->toIso8601String(),
            'end_at'             => $this->end_at?->toIso8601String(),
            'starts_at'          => $this->start_at?->toIso8601String(),
            'ends_at'            => $this->end_at?->toIso8601String(),
            'user_progress'      => $userChallenge ? [
                'status'       => $userChallenge->status,
                'progress'     => (int) $userChallenge->progress,
                'joined_at'    => $userChallenge->joined_at?->toIso8601String(),
                'completed_at' => $userChallenge->completed_at?->toIso8601String(),
            ] : null,
        ];
    }
}