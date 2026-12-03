<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChallengeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Ambil relasi userChallenges yang sudah di-eager-load khusus untuk user login
        $userChallenge = $this->whenLoaded('userChallenges', fn () => $this->userChallenges->first());

        return [
            'id'                 => $this->id,
            'title'              => $this->title,
            'description'        => $this->description,
            'required_level'     => $this->level?->level_number ?? 1,
            'target_waste_class' => $this->target_waste_class,
            'target_count'       => $this->target_count,
            'xp_reward'          => $this->xp_reward,
            'point_reward'       => $this->point_reward,
            'is_ad_hoc'          => $this->is_ad_hoc,
            'start_at'           => $this->start_at?->toIso8601String(),
            'end_at'             => $this->end_at?->toIso8601String(),
            'user_progress'      => $userChallenge ? [
                'status'       => $userChallenge->status,
                'progress'     => $userChallenge->progress,
                'joined_at'    => $userChallenge->joined_at?->toIso8601String(),
                'completed_at' => $userChallenge->completed_at?->toIso8601String(),
            ] : null,
        ];
    }
}