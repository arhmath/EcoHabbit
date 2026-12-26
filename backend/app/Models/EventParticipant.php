<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventParticipant extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'event_id',
        'user_id',
        'registered_at',
    ];

    protected function casts(): array
    {
        return [
            'event_id'      => 'integer',
            'user_id'       => 'integer',
            'registered_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
