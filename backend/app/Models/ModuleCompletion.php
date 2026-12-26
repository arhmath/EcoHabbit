<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleCompletion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'module_id',
        'reflection_text',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id'      => 'integer',
            'module_id'    => 'integer',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(LevelModule::class, 'module_id');
    }
}
