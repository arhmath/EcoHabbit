<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserChallenge extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'challenge_id',
        'progress',
        'status',       // 'joined' | 'completed' | 'expired'
        'joined_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'progress'     => 'integer',
            'joined_at'    => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(Challenge::class);
    }
}