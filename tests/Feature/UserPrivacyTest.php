<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserPrivacyTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_is_encrypted_and_dates_are_cast(): void
    {
        $user = User::create([
            'username' => 'privacy-user',
            'email' => 'privacy@example.com',
            'phone' => '123456789',
            'password' => 'password123',
        ]);
        $user->forceFill([
            'identity_number' => '123456789012',
            'birthday' => '2000-01-02',
            'age_verified_at' => '2026-01-02 03:04:05',
        ])->save();

        $raw = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotSame('123456789012', $raw->identity_number);
        $this->assertSame('privacy@example.com', $raw->email);
        $this->assertSame('123456789', $raw->phone);

        $user->refresh();
        $this->assertSame('123456789012', $user->identity_number);
        $this->assertSame('2000-01-02', $user->birthday->format('Y-m-d'));
        $this->assertSame('2026-01-02 03:04:05', $user->age_verified_at->format('Y-m-d H:i:s'));
        $this->assertArrayNotHasKey('identity_number', $user->toArray());
    }

    public function test_password_reset_uses_an_opaque_identifier(): void
    {
        config([
            'services.emailjs.service_id' => 'test-service',
            'services.emailjs.otp_template_id' => 'test-template',
            'services.emailjs.public_key' => 'test-public-key',
            'services.emailjs.private_key' => 'test-private-key',
        ]);
        Http::fake();

        $user = User::create([
            'username' => 'reset-user',
            'email' => 'reset@example.com',
            'password' => 'password123',
        ]);

        $this->postJson('/api/forgot-password', [
            'email' => 'reset@example.com',
        ])->assertOk();

        $record = DB::table('password_reset_otps')->first();
        $this->assertNotNull($record);
        $this->assertSame(64, strlen($record->identifier));
        $this->assertStringNotContainsString('reset@example.com', $record->identifier);

        $otp = null;
        Http::assertSent(function (Request $request) use (&$otp) {
            $otp = $request['template_params']['otp'];
            return $request->url() === 'https://api.emailjs.com/api/v1.0/email/send';
        });
        $this->assertNotNull($otp);

        $this->postJson('/api/reset-password', [
            'email' => 'reset@example.com',
            'otp' => '000000',
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertStatus(400);
        $this->assertDatabaseCount('password_reset_otps', 1);

        $this->postJson('/api/reset-password', [
            'email' => 'reset@example.com',
            'otp' => $otp,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertOk();

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
        $this->assertDatabaseCount('password_reset_otps', 0);
    }
}
