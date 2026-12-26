<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WasteDetection extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'submission_id',
        'waste_class',
        'quantity',
        'confidence',
        'is_corrected',
    ];

    protected function casts(): array
    {
        return [
            'quantity'     => 'integer',
            'confidence'   => 'float',
            'is_corrected' => 'boolean',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(WasteSubmission::class, 'submission_id');
    }
}