<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LevelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'               => (int) $this->id,
            'level'            => (int) $this->level_number,
            'level_number'     => (int) $this->level_number,
            'name'             => $this->name,
            'min_xp'           => (int) $this->min_xp,
            'can_create_event' => (bool) $this->can_create_event,
            'description'      => $this->description,
        ];
    }
}
