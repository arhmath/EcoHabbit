<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LevelModule extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'level_id',
        'title',
        'content',
        'order_no',
    ];

    protected function casts(): array
    {
        return [
            'level_id' => 'integer',
            'order_no' => 'integer',
        ];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class);
    }

    public function completions(): HasMany
    {
        return $this->hasMany(ModuleCompletion::class, 'module_id');
    }
}
