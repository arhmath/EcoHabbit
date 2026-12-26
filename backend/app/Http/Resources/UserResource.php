<?php

namespace App\Http\Resources;

use App\Models\Level;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $levelModel = $this->relationLoaded('level') ? $this->level : $this->level()->first();
        $streakModel = $this->relationLoaded('streak') ? $this->streak : $this->streak()->first();

        $currentLevelNumber = (int) ($levelModel?->level_number ?? 1);
        $nextLevelXp = Level::where('level_number', '>', $currentLevelNumber)
            ->orderBy('level_number')
            ->value('min_xp');

        $avatarUrl = null;
        if ($this->avatar_url) {
            $avatarUrl = (str_starts_with($this->avatar_url, 'http://') || str_starts_with($this->avatar_url, 'https://') || str_starts_with($this->avatar_url, 'data:'))
                ? $this->avatar_url
                : Storage::disk('public')->url($this->avatar_url);
        }

        $todayWib = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        return [
            'id'             => (int) $this->id,
            'name'           => $this->name,
            'email'          => $this->email,
            'role'           => $this->role,
            'is_active'      => (bool) ($this->is_active ?? true),
            'total_xp'       => (int) ($this->total_xp ?? 0),
            'xp'             => (int) ($this->total_xp ?? 0),
            'points_balance' => (int) ($this->points_balance ?? 0),
            'points'         => (int) ($this->points_balance ?? 0),
            'avatar_url'     => $avatarUrl,
            'level'          => $this->whenLoaded('level', fn () => new LevelResource($this->level), $currentLevelNumber),
            'level_number'   => $currentLevelNumber,
            'level_name'     => $levelModel?->name ?? 'Bibit',
            'level_min_xp'   => (int) ($levelModel?->min_xp ?? 0),
            'next_level_xp'  => $nextLevelXp !== null ? (int) $nextLevelXp : null,
            'streak_current' => (int) ($streakModel?->current_streak ?? 0),
            'streak_longest' => (int) ($streakModel?->longest_streak ?? 0),
            'active_today'   => $streakModel?->last_activity_date?->toDateString() === $todayWib,
            'created_at'     => $this->created_at,
        ];
    }
}
