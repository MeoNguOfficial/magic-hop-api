<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Beatmap extends Model
{
    use HasFactory;

    protected $table = 'beatmaps';

    protected $fillable = [
        'name',
        'artist',
        'speed',
        'genre',
        'bpm',
        'copyright_status',
        'no_fake_block',
        'url',
        'warning_alert',
        'day_show',
        'day_hide',
        'is_available',
        'beats',
        'is_beatmap_can_use_with_piano',
        'beats_for_piano',
        'is_beatmap_can_use_with_shooter',
        'beats_for_shooter',
    ];

    protected $casts = [
        'speed' => 'integer',
        'bpm' => 'integer',
        'no_fake_block' => 'boolean',
        'is_available' => 'boolean',
        'day_show' => 'date',
        'day_hide' => 'date',
        'beats' => 'array', // Tự động hóa Cast JSON string sang PHP Array
        'is_beatmap_can_use_with_piano' => 'boolean',
        'beats_for_piano' => 'array',
        'is_beatmap_can_use_with_shooter' => 'boolean',
        'beats_for_shooter' => 'array',
    ];

    public function beatsForMode(string $mode): ?array
    {
        return match ($mode) {
            'hopper' => $this->beats,
            'piano' => $this->is_beatmap_can_use_with_piano ? $this->beats : $this->beats_for_piano,
            'shooter' => $this->is_beatmap_can_use_with_shooter ? $this->beats : $this->beats_for_shooter,
            default => throw new \InvalidArgumentException("Unsupported game mode: {$mode}"),
        };
    }
}
