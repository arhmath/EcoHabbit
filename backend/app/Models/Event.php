<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Event extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'created_by',
        'title',
        'description',
        'location',
        'event_date',
        'ends_at',
        'capacity',
        'status',
        'moderation_status',
        'review_note',
        'poster_key',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'created_by'  => 'integer',
            'capacity'    => 'integer',
            'event_date'  => 'datetime',
            'ends_at'     => 'datetime',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(EventParticipant::class);
    }

    public function resolvedStatus(): string
    {
        if (in_array($this->moderation_status, ['pending', 'approved', 'rejected', 'cancelled'], true)) {
            return $this->moderation_status;
        }

        return $this->status === 'cancelled' ? 'cancelled' : 'approved';
    }
}
