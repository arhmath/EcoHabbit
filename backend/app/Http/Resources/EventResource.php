<?php

namespace App\Http\Resources;

use App\Services\WasteStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $startsAt = $this->event_date;
        $endsAt = $this->ends_at ?? $startsAt?->copy()->addHours(2);
        $creator = $this->relationLoaded('creator') ? $this->creator : $this->creator()->first();

        return [
            'id'            => (int) $this->id,
            'title'         => $this->title,
            'description'   => $this->description ?? '',
            'location'      => $this->location,
            'starts_at'     => $startsAt?->toIso8601String() ?? now()->toIso8601String(),
            'ends_at'       => $endsAt?->toIso8601String() ?? now()->addHours(2)->toIso8601String(),
            'quota'         => (int) $this->capacity,
            'status'        => $this->resolvedStatus(),
            'review_note'   => $this->review_note,
            'proposer_name' => $creator?->name ?? 'Pengguna EcoHabbit',
            'is_mine'       => $request->user()?->id === (int) $this->created_by,
            'poster_url'    => $this->poster_key ? app(WasteStorageService::class)->url($this->poster_key) : null,
        ];
    }
}
