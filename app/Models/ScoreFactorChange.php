<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScoreFactorChange extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'admin_id',
        'old_multiplier',
        'new_multiplier',
        'changed_at',
    ];

    protected $casts = [
        'old_multiplier' => 'decimal:2',
        'new_multiplier' => 'decimal:2',
        'changed_at' => 'datetime',
    ];

    public function scoreFactor(): BelongsTo
    {
        return $this->belongsTo(ScoreFactor::class);
    }
}
