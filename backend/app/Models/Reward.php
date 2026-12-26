<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reward extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'title',
        'description',
        'terms',
        'partner',
        'type',
        'reward_category',
        'point_cost',
        'stock',
        'valid_until',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'point_cost'  => 'integer',
            'stock'       => 'integer',
            'valid_until' => 'date:Y-m-d',
            'is_active'   => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(Redemption::class);
    }

    public function resolvedType(): string
    {
        if (in_array($this->reward_category, ['voucher', 'merchandise', 'donasi'], true)) {
            return $this->reward_category;
        }

        return $this->type === 'voucher' ? 'voucher' : 'merchandise';
    }
}
