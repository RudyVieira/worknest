<?php

namespace Tests\Feature\Security;

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    public function test_suspended_users_cannot_log_in(): void
    {
        $user = User::factory()->create(['status' => 'SUSPENDED']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_an_open_session_ends_when_the_account_is_suspended(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/my-reservations')->assertOk();

        $user->update(['status' => 'SUSPENDED']);

        $this->get('/my-reservations')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_reset_does_not_reveal_whether_an_account_exists(): void
    {
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);
        $known = session('status');
        $this->flushSession();
        $this->post('/forgot-password', ['email' => 'unknown@example.com'])->assertSessionHasNoErrors();

        $this->assertNotNull($known);
        $this->assertSame($known, session('status'));
    }

    public function test_account_with_reservations_is_kept_with_an_explanation(): void
    {
        $user = User::factory()->create();
        Reservation::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/profile')
            ->assertSessionHasErrorsIn('userDeletion', 'password');

        $this->assertModelExists($user);
        $this->assertAuthenticated();
    }

    public function test_users_cannot_see_pay_or_cancel_the_reservation_of_someone_else(): void
    {
        $reservation = Reservation::factory()->pending()->create();
        $this->actingAs(User::factory()->create());

        $this->get("/reservations/{$reservation->id}")->assertForbidden();
        $this->get("/payment/{$reservation->id}")->assertForbidden();
        $this->get("/payment/{$reservation->id}/success")->assertForbidden();
        $this->post("/reservations/{$reservation->id}/cancel")->assertForbidden();
    }

    public function test_unavailable_spaces_are_not_public(): void
    {
        $space = Space::factory()->disabled()->create();

        $this->get("/spaces/{$space->id}")->assertNotFound();
        $this->actingAs($this->userWithRole('admin'))->get("/spaces/{$space->id}")->assertOk();
    }

    public function test_malformed_parameters_do_not_crash_public_pages(): void
    {
        $space = Space::factory()->available()->create();

        $this->get("/spaces/{$space->id}?date=not-a-date")->assertOk();
        $this->get('/spaces?search[]=x&capacity=abc')->assertOk();
    }

    public function test_space_names_cannot_inject_script_into_the_map(): void
    {
        Space::factory()->available()->create(['name' => '${alert(1)}</script><script>alert(2)</script>']);

        $html = $this->get('/spaces')->assertOk()->getContent();

        $this->assertStringNotContainsString('bindPopup(`', $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
    }

    public function test_security_headers_are_sent(): void
    {
        $response = $this->get('/spaces');

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp);
    }
}
