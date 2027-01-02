<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserScore extends Model
{
    use HasFactory;

    protected $table = 'user_scores_hopper';

    protected $fillable = [
        'user_id',
        'beatmap_id',
        'score',
        'is_normal_mode_passed',
    ];

    protected $casts = [
        'beatmap_id'            => 'integer',
        'score'                 => 'integer',
        'is_normal_mode_passed' => 'boolean',
    ];

    public static function forGameMode(string $gameMode): self
    {
        return match ($gameMode) {
            'hopper' => new self(),
            'shooter' => new UserScoreShooter(),
            'piano' => new UserScorePiano(),
            default => throw new \InvalidArgumentException("Unsupported game mode: {$gameMode}"),
        };
    }

    public function gameMode(): string
    {
        return match ($this->getTable()) {
            'user_scores_hopper' => 'hopper',
            'user_scores_shooter' => 'shooter',
            'user_scores_piano' => 'piano',
            default => throw new \LogicException('Unsupported score table.'),
        };
    }

    /**
     * Liên kết ngược tới bảng Users (Khóa ngoại user_id dạng string ULID)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * Liên kết ngược tới bảng Beatmaps (Khóa ngoại beatmap_id dạng BigInteger)
     */
    public function beatmap(): BelongsTo
    {
        return $this->belongsTo(Beatmap::class, 'beatmap_id', 'id');
    }
}
