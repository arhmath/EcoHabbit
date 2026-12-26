<?php

namespace App\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RedemptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $reward = $this->relationLoaded('reward') ? $this->reward : $this->reward()->first();
        $todayWib = CarbonImmutable::now('Asia/Jakarta')->toDateString();

        $validUntil = $reward?->valid_until
            ? $reward->valid_until->format('Y-m-d')
            : CarbonImmutable::now('Asia/Jakarta')->addMonths(6)->toDateString();

        $status = match ($this->status) {
            'used'      => 'used',
            'cancelled' => 'expired',
            default     => ($validUntil < $todayWib ? 'expired' : 'active'),
        };

        $payload = [
            'id'           => (int) $this->id,
            'reward_id'    => (int) $this->reward_id,
            'reward_title' => $reward?->title ?? 'Reward',
            'partner'      => $reward?->partner ?: 'EcoHabbit',
            'points_spent' => (int) $this->points_spent,
            'code'         => $this->code,
            'status'       => $status,
            'redeemed_at'  => $this->redeemed_at?->toIso8601String() ?? now()->toIso8601String(),
            'valid_until'  => $validUntil,
        ];

        if ($this->relationLoaded('user') && $this->user) {
            $payload['user_name'] = $this->user->name;
        }

        return $payload;
    }
}
