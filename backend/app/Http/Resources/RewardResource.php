<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RewardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $validUntil = $this->valid_until
            ? $this->valid_until->format('Y-m-d')
            : CarbonImmutable::now('Asia/Jakarta')->addMonths(6)->toDateString();

        return [
            'id'           => (int) $this->id,
            'title'        => $this->title,
            'description'  => $this->description ?? '',
            'terms'        => $this->terms ?? '',
            'partner'      => $this->partner ?: 'EcoHabbit',
            'type'         => $this->resolvedType(),
            'points_price' => (int) $this->point_cost,
            'point_cost'   => (int) $this->point_cost,
            'stock'        => (int) $this->stock,
            'valid_until'  => $validUntil,
            'is_active'    => (bool) $this->is_active,
        ];
    }
}
