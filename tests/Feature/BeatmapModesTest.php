<?php

namespace Tests\Feature;

use App\Models\Beatmap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BeatmapModesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'username' => 'admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'is_admin' => true,
        ]);
    }

    public function test_create_without_mode_fields_uses_shared_beats(): void
    {
        $response = $this->actingAs($this->admin())->postJson('/api/admin/beatmaps', [
            'name' => 'Shared beatmap',
            'url' => 'https://example.com/song.mp3',
            'beats' => [1, 2, 3],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.is_beatmap_can_use_with_piano', true)
            ->assertJsonPath('data.is_beatmap_can_use_with_shooter', true)
            ->assertJsonPath('data.beats_for_piano', null)
            ->assertJsonPath('data.beats_for_shooter', null)
            ->assertJsonPath('data.is_piano_available', true)
            ->assertJsonPath('data.is_shooter_available', true);

        $beatmap = Beatmap::findOrFail($response->json('data.id'));
        $this->assertSame([1, 2, 3], $beatmap->beatsForMode('piano'));
        $this->assertSame([1, 2, 3], $beatmap->beatsForMode('shooter'));
    }

    public function test_import_update_and_read_modes_with_private_or_missing_beats(): void
    {
        $admin = $this->admin();
        $response = $this->actingAs($admin)->postJson('/api/admin/beatmaps/import-json', [
            'name' => 'Mode beatmap',
            'url' => 'https://example.com/song.mp3',
            'beats' => [1, 2, 3],
            'is_beatmap_can_use_with_piano' => false,
            'beats_for_piano' => [4, 5],
            'is_beatmap_can_use_with_shooter' => false,
            'beats_for_shooter' => [6, 7],
        ]);
        $response->assertCreated()
            ->assertJsonPath('data.beats_for_piano', [4, 5])
            ->assertJsonPath('data.beats_for_shooter', [6, 7]);

        $id = $response->json('data.id');
        $beatmap = Beatmap::findOrFail($id);
        $this->assertSame([4, 5], $beatmap->beatsForMode('piano'));
        $this->assertSame([6, 7], $beatmap->beatsForMode('shooter'));

        $this->actingAs($admin)->putJson("/api/admin/beatmaps/{$id}", [
            'is_beatmap_can_use_with_piano' => true,
            'beats_for_shooter' => null,
        ])->assertOk()
            ->assertJsonPath('data.is_piano_available', true)
            ->assertJsonPath('data.is_shooter_available', false)
            ->assertJsonPath('data.beats_for_piano', [4, 5]);

        $this->getJson("/api/beatmaps/{$id}")
            ->assertOk()
            ->assertJsonPath('data.is_beatmap_can_use_with_piano', true)
            ->assertJsonPath('data.is_beatmap_can_use_with_shooter', false)
            ->assertJsonPath('data.is_shooter_available', false);

        $beatmap->refresh();
        $this->assertSame([1, 2, 3], $beatmap->beatsForMode('piano'));
        $this->assertNull($beatmap->beatsForMode('shooter'));

        $this->actingAs($admin)->putJson("/api/admin/beatmaps/{$id}", [
            'is_beatmap_can_use_with_piano' => false,
            'beats_for_piano' => null,
        ])->assertOk()
            ->assertJsonPath('data.is_piano_available', false)
            ->assertJsonPath('data.is_shooter_available', false);
    }

    public function test_mode_fields_reject_invalid_types(): void
    {
        $this->actingAs($this->admin())->postJson('/api/admin/beatmaps', [
            'name' => 'Invalid beatmap',
            'url' => 'https://example.com/song.mp3',
            'beats' => [1],
            'is_beatmap_can_use_with_piano' => 'yes',
            'beats_for_shooter' => 'not-an-array',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['is_beatmap_can_use_with_piano', 'beats_for_shooter']);
    }
}
