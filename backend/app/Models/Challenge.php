<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Challenge extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'level_id',
        'title',
        'description',
        'category',
        'criteria',
        'verification',
        'daily_quota',
        'target_waste_class',
        'target_count',
        'xp_reward',
        'point_reward',
        'is_ad_hoc',
        'is_active',
        'start_at',
        'end_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'daily_quota'  => 'integer',
            'target_count' => 'integer',
            'xp_reward'    => 'integer',
            'point_reward' => 'integer',
            'is_ad_hoc'    => 'boolean',
            'is_active'    => 'boolean',
            'start_at'     => 'datetime',
            'end_at'       => 'datetime',
        ];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function userChallenges(): HasMany
    {
        return $this->hasMany(UserChallenge::class);
    }

    public function todaySubmissions(): HasMany
    {
        return $this->hasMany(WasteSubmission::class, 'challenge_id');
    }
}