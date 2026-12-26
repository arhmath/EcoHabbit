<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointTransaction extends Model
{
    // Tabel ini bersifat append-only (buku besar/ledger), hanya punya created_at
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'type',        // 'earn' | 'redeem' | 'adjust'
        'amount',
        'source_type',
        'source_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount'     => 'integer',
            'source_id'  => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}