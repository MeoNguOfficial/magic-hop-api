<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSetting extends Model
{
    use HasFactory;

    protected $table = 'user_settings';

    protected $fillable = [
        'user_id',
        'allow_background_music',
        'is_game_muted',
        'is_menu_muted',
        'is_mfx_game_over_muted',
        'is_play_sfx_muted',
        'is_pregame_muted',
        'is_preview_muted',
        'is_round_muted',
        'is_sfx_muted',
        'is_ui_muted',
        'preserve_pitch_enabled',
        'game_volume',
        'menu_volume',
        'mfx_game_over_volume',
        'play_sfx_volume',
        'pregame_volume',
        'preview_volume',
        'round_volume',
        'sfx_volume',
        'ui_volume',
        'antialiasing_enabled',
        'ball_aura_enabled',
        'ball_trail_enabled',
        'bg_particles_enabled',
        'dynamic_colors_enabled',
        'shockwaves_enabled',
        'show_boundaries_enabled',
        'tile_animations_enabled',
        'ui_animations_enabled',
        'visualizer_enabled',
        'graphics_quality',
        'spawn_animation_mode',
        'tile_detail_scale',
        'blocks_ahead_limit',
        'blocks_behind_limit',
        'bot_assist_enabled',
        'invert_controls_enabled',
        'is_relative_pc',
        'raw_input_enabled',
        'relax_mode_enabled',
        'sensitivity',
        'selected_language',
        'selected_song_index',
        'is_master_muted',
        'is_break_block_muted',
        'master_volume',
        'break_block_volume',
        'performance_mode_enabled',
        'smooth_fix_enabled',
        'prefer_discrete_gpu',
        'antialiasing_mode',
        'tile_bounce_enabled',
        'dynamic_bounce_speed_enabled',
        'block_shatter_enabled',
        'ball_glow_enabled',
        'advanced_boundaries_enabled',
        'show_hitbox_enabled',
        'fps_display_mode',
        'fps_sync_mode',
        'max_fps',
        'detected_refresh_rate',
        'pointer_lock_control_enabled',
        'easy_mode_enabled',
        'hard_mode_enabled',
        'asian_mode_enabled',
        'last_chance_enabled',
        'fake_blocks_enabled',
        'haptic_feedback_enabled',
        'auto_fullscreen_enabled',
        'sw_auto_update_enabled',
        'settings_font_size',
        'scrollbar_mode',
        'selected_background',
        'selected_ball_color',
        'selected_ball_pattern',
        'selected_environment',
        'selected_pulse_style',
        'selected_boundary_particle_style',
    ];

    protected $casts = [
        // Audio Booleans
        'allow_background_music' => 'boolean',
        'is_game_muted' => 'boolean',
        'is_menu_muted' => 'boolean',
        'is_mfx_game_over_muted' => 'boolean',
        'is_play_sfx_muted' => 'boolean',
        'is_pregame_muted' => 'boolean',
        'is_preview_muted' => 'boolean',
        'is_round_muted' => 'boolean',
        'is_sfx_muted' => 'boolean',
        'is_ui_muted' => 'boolean',
        'preserve_pitch_enabled' => 'boolean',

        // Audio Volumes (Floats)
        'game_volume' => 'float',
        'menu_volume' => 'float',
        'mfx_game_over_volume' => 'float',
        'play_sfx_volume' => 'float',
        'pregame_volume' => 'float',
        'preview_volume' => 'float',
        'round_volume' => 'float',
        'sfx_volume' => 'float',
        'ui_volume' => 'float',

        // Graphics Booleans
        'antialiasing_enabled' => 'boolean',
        'ball_aura_enabled' => 'boolean',
        'ball_trail_enabled' => 'boolean',
        'bg_particles_enabled' => 'boolean',
        'dynamic_colors_enabled' => 'boolean',
        'shockwaves_enabled' => 'boolean',
        'show_boundaries_enabled' => 'boolean',
        'tile_animations_enabled' => 'boolean',
        'ui_animations_enabled' => 'boolean',
        'visualizer_enabled' => 'boolean',
        'tile_detail_scale' => 'integer',

        // Gameplay
        'blocks_ahead_limit' => 'integer',
        'blocks_behind_limit' => 'integer',
        'bot_assist_enabled' => 'boolean',
        'invert_controls_enabled' => 'boolean',
        'is_relative_pc' => 'boolean',
        'raw_input_enabled' => 'boolean',
        'relax_mode_enabled' => 'boolean',
        'sensitivity' => 'float',
        'selected_song_index' => 'integer',
        'is_master_muted' => 'boolean',
        'is_break_block_muted' => 'boolean',
        'master_volume' => 'float',
        'break_block_volume' => 'float',
        'performance_mode_enabled' => 'boolean',
        'smooth_fix_enabled' => 'boolean',
        'prefer_discrete_gpu' => 'boolean',
        'tile_bounce_enabled' => 'boolean',
        'dynamic_bounce_speed_enabled' => 'boolean',
        'block_shatter_enabled' => 'boolean',
        'ball_glow_enabled' => 'boolean',
        'advanced_boundaries_enabled' => 'boolean',
        'show_hitbox_enabled' => 'boolean',
        'max_fps' => 'integer',
        'detected_refresh_rate' => 'integer',
        'pointer_lock_control_enabled' => 'boolean',
        'easy_mode_enabled' => 'boolean',
        'hard_mode_enabled' => 'boolean',
        'asian_mode_enabled' => 'boolean',
        'last_chance_enabled' => 'boolean',
        'fake_blocks_enabled' => 'boolean',
        'haptic_feedback_enabled' => 'boolean',
        'auto_fullscreen_enabled' => 'boolean',
        'sw_auto_update_enabled' => 'boolean',
    ];

    /**
     * Liên kết ngược lại Model User (Sử dụng chuỗi ULID)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
