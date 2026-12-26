<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WasteSubmission extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'challenge_id',
        'image_key',
        'status',         // 'pending' | 'confirmed' | 'rejected'
        'xp_awarded',
        'points_awarded',
        'submitted_at',
        'confirmed_at',
    ];

    protected function casts(): array
    {
        return [
            'xp_awarded'     => 'integer',
            'points_awarded' => 'integer',
            'submitted_at'   => 'datetime',
            'confirmed_at'   => 'datetime',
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

    public function detections(): HasMany
    {
        return $this->hasMany(WasteDetection::class, 'submission_id');
    }
}