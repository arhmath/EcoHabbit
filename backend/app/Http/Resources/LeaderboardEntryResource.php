<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class LeaderboardEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $avatarUrl = null;
        if ($this->avatar_url) {
            $avatarUrl = (str_starts_with($this->avatar_url, 'http://') || str_starts_with($this->avatar_url, 'https://') || str_starts_with($this->avatar_url, 'data:'))
                ? $this->avatar_url
                : Storage::disk('public')->url($this->avatar_url);
        }

        return [
            'rank'       => (int) $this->rank,
            'user_id'    => (int) $this->id,
            'name'       => $this->name,
            'avatar_url' => $avatarUrl,
            'level'      => (int) ($this->level?->level_number ?? 1),
            'level_name' => $this->level?->name ?? 'Bibit',
            'xp'         => (int) $this->period_xp,
            'is_me'      => $request->user()?->id === $this->id,
        ];
    }
}