<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'user_id' => $this->user_id,

            // Nhóm lại thành các object con cho client/game engine dễ quản lý
            'audio' => [
                'allow_background_music'  => (bool) $this->allow_background_music,
                'is_game_muted'           => (bool) $this->is_game_muted,
                'is_menu_muted'           => (bool) $this->is_menu_muted,
                'is_mfx_game_over_muted'  => (bool) $this->is_mfx_game_over_muted,
                'is_play_sfx_muted'       => (bool) $this->is_play_sfx_muted,
                'is_pregame_muted'        => (bool) $this->is_pregame_muted,
                'is_preview_muted'        => (bool) $this->is_preview_muted,
                'is_round_muted'          => (bool) $this->is_round_muted,
                'is_sfx_muted'            => (bool) $this->is_sfx_muted,
                'is_ui_muted'             => (bool) $this->is_ui_muted,
                'preserve_pitch_enabled'  => (bool) $this->preserve_pitch_enabled,
                'game_volume'             => (float) $this->game_volume,
                'menu_volume'             => (float) $this->menu_volume,
                'mfx_game_over_volume'    => (float) $this->mfx_game_over_volume,
                'play_sfx_volume'         => (float) $this->play_sfx_volume,
                'pregame_volume'          => (float) $this->pregame_volume,
                'preview_volume'          => (float) $this->preview_volume,
                'round_volume'            => (float) $this->round_volume,
                'sfx_volume'              => (float) $this->sfx_volume,
                'ui_volume'               => (float) $this->ui_volume,
                'is_master_muted'         => (bool) $this->is_master_muted,
                'is_break_block_muted'    => (bool) $this->is_break_block_muted,
                'master_volume'           => (float) $this->master_volume,
                'break_block_volume'      => (float) $this->break_block_volume,
            ],

            'graphics' => [
                'antialiasing_enabled'    => (bool) $this->antialiasing_enabled,
                'ball_aura_enabled'       => (bool) $this->ball_aura_enabled,
                'ball_trail_enabled'      => (bool) $this->ball_trail_enabled,
                'bg_particles_enabled'    => (bool) $this->bg_particles_enabled,
                'dynamic_colors_enabled'  => (bool) $this->dynamic_colors_enabled,
                'shockwaves_enabled'      => (bool) $this->shockwaves_enabled,
                'show_boundaries_enabled' => (bool) $this->show_boundaries_enabled,
                'tile_animations_enabled' => (bool) $this->tile_animations_enabled,
                'ui_animations_enabled'   => (bool) $this->ui_animations_enabled,
                'visualizer_enabled'      => (bool) $this->visualizer_enabled,
                'graphics_quality'        => $this->graphics_quality,
                'spawn_animation_mode'    => $this->spawn_animation_mode,
                'tile_detail_scale'       => (int) $this->tile_detail_scale,
                'performance_mode_enabled' => (bool) $this->performance_mode_enabled,
                'smooth_fix_enabled'      => (bool) $this->smooth_fix_enabled,
                'prefer_discrete_gpu'     => (bool) $this->prefer_discrete_gpu,
                'antialiasing_mode'       => $this->antialiasing_mode,
                'tile_bounce_enabled'     => (bool) $this->tile_bounce_enabled,
                'dynamic_bounce_speed_enabled' => (bool) $this->dynamic_bounce_speed_enabled,
                'block_shatter_enabled'   => (bool) $this->block_shatter_enabled,
                'ball_glow_enabled'       => (bool) $this->ball_glow_enabled,
                'advanced_boundaries_enabled' => (bool) $this->advanced_boundaries_enabled,
                'show_hitbox_enabled'     => (bool) $this->show_hitbox_enabled,
                'fps_display_mode'        => $this->fps_display_mode,
                'fps_sync_mode'           => $this->fps_sync_mode,
                'max_fps'                 => (int) $this->max_fps,
                'detected_refresh_rate'   => (int) $this->detected_refresh_rate,
            ],

            'gameplay' => [
                'blocks_ahead_limit'      => (int) $this->blocks_ahead_limit,
                'blocks_behind_limit'     => (int) $this->blocks_behind_limit,
                'bot_assist_enabled'      => (bool) $this->bot_assist_enabled,
                'invert_controls_enabled' => (bool) $this->invert_controls_enabled,
                'is_relative_pc'          => (bool) $this->is_relative_pc,
                'raw_input_enabled'       => (bool) $this->raw_input_enabled,
                'relax_mode_enabled'      => (bool) $this->relax_mode_enabled,
                'sensitivity'             => (float) $this->sensitivity,
                'pointer_lock_control_enabled' => (bool) $this->pointer_lock_control_enabled,
                'easy_mode_enabled'       => (bool) $this->easy_mode_enabled,
                'hard_mode_enabled'       => (bool) $this->hard_mode_enabled,
                'asian_mode_enabled'      => (bool) $this->asian_mode_enabled,
                'last_chance_enabled'     => (bool) $this->last_chance_enabled,
                'fake_blocks_enabled'     => (bool) $this->fake_blocks_enabled,
                'haptic_feedback_enabled' => (bool) $this->haptic_feedback_enabled,
            ],

            'misc' => [
                'selected_language'       => $this->selected_language,
                'selected_song_index'     => (int) $this->selected_song_index,
                'auto_fullscreen_enabled' => (bool) $this->auto_fullscreen_enabled,
                'sw_auto_update_enabled'  => (bool) $this->sw_auto_update_enabled,
                'settings_font_size'      => $this->settings_font_size,
                'scrollbar_mode'          => $this->scrollbar_mode,
                'selected_background'     => $this->selected_background,
                'selected_ball_color'     => $this->selected_ball_color,
                'selected_ball_pattern'   => $this->selected_ball_pattern,
                'selected_environment'    => $this->selected_environment,
                'selected_pulse_style'    => $this->selected_pulse_style,
                'selected_boundary_particle_style' => $this->selected_boundary_particle_style,
            ]
        ];
    }
}
