<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Redemption extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'reward_id',
        'points_spent',
        'code',
        'status',
        'redeemed_at',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'user_id'      => 'integer',
            'reward_id'    => 'integer',
            'points_spent' => 'integer',
            'redeemed_at'  => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(Reward::class);
    }
}
