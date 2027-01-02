<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScoreFactor extends Model
{
    public $timestamps = false;

    protected $fillable = ['multiplier'];

    protected $casts = [
        'multiplier' => 'decimal:2',
        'save_to_leaderboard' => 'boolean',
    ];

    public function changes(): HasMany
    {
        return $this->hasMany(ScoreFactorChange::class);
    }
}
