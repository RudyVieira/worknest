<?php

namespace Tests\Feature\Auth;

use App\Models\Space;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/verify-email');

        $response->assertStatus(200);
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        Event::fake();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->actingAs($user)->get($verificationUrl);

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(route('dashboard', absolute: false).'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email')]
        );

        $this->actingAs($user)->get($verificationUrl);

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_booking_and_administration_require_a_verified_email(): void
    {
        $space = Space::factory()->available()->create();
        $user = $this->userWithRole('owner', ['email_verified_at' => null]);

        $this->actingAs($user)->from("/spaces/{$space->id}")->post("/spaces/{$space->id}/book")->assertRedirect('/verify-email');
        $this->get('/admin')->assertRedirect('/verify-email');
        $this->get('/spaces')->assertOk();

        // Once verified, the customer returns to the page they came from
        $this->from("/spaces/{$space->id}")->post("/spaces/{$space->id}/book");
        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]))
            ->assertRedirect("/spaces/{$space->id}");
        $this->get('/admin')->assertOk();
    }

    public function test_the_email_is_in_french(): void
    {
        $user = User::factory()->unverified()->create();
        $mail = (new VerifyEmail)->toMail($user);

        $this->assertSame('Confirmez votre adresse e-mail', $mail->subject);
        $this->assertDoesNotMatchRegularExpression('/Hello|Regards|trouble|rights reserved|Verify Email/', (string) $mail->render());
    }
}
