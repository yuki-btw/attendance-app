<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * テストケースID 16：★ メール認証機能
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_mail_is_sent_after_registration(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => '認証 太郎',
            'email' => 'verify@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/email/verify');

        Notification::assertSentTo(User::where('email', 'verify@example.com')->first(), VerifyEmail::class);
    }

    public function test_verification_notice_page_has_link_to_mail_site(): void
    {
        $this->actingAs(User::factory()->unverified()->create())
            ->get('/email/verify')
            ->assertOk()
            ->assertSee('認証はこちらから')
            ->assertSee('http://localhost:8025', false)
            ->assertSee('認証メールを再送する');
    }

    public function test_unverified_user_is_sent_to_verification_notice(): void
    {
        User::factory()->unverified()->create(['email' => 'un@example.com', 'password' => 'password']);

        $this->post('/login', ['email' => 'un@example.com', 'password' => 'password'])
            ->assertRedirect('/email/verify');

        $this->get('/attendance')->assertRedirect('/email/verify');
    }

    public function test_verification_mail_can_be_resent(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->post('/email/verification-notification')->assertRedirect();

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_completing_verification_moves_to_attendance_screen(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect('/attendance?verified=1');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get('/attendance')->assertOk();
    }
}
