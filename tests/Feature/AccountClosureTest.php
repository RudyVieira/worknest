<?php

namespace Tests\Feature;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Services\InvoiceIssuer;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class AccountClosureTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    public function test_an_account_with_past_reservations_is_anonymized(): void
    {
        $user = User::factory()->create(['firstname' => 'Camille', 'lastname' => 'Martin', 'email' => 'camille@example.com']);
        $reservation = Reservation::factory()->for($user)->paid()->create(['start_datetime' => now()->subWeek()]);
        $invoice = app(InvoiceIssuer::class)->invoice($reservation);

        $this->close($user)->assertRedirect('/')->assertSessionHas('success');
        $this->assertGuest();

        $row = json_encode($user->refresh()->getAttributes());
        $this->assertStringNotContainsStringIgnoringCase('camille', $row);
        $this->assertStringNotContainsString('Martin', $row);
        $this->assertTrue($user->isAnonymized());
        $this->assertModelExists($reservation);
        $this->assertSame('Camille Martin', $invoice->refresh()->details['customer']['name']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();

        // The address can be used for a new account
        $this->post('/register', [
            'firstname' => 'Camille', 'lastname' => 'Martin', 'email' => 'camille@example.com',
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_commitments_must_be_settled_first(): void
    {
        $client = User::factory()->create();
        $upcoming = Reservation::factory()->for($client)->paid()->create(['start_datetime' => now()->addWeek()]);
        $this->close($client)->assertSessionHasErrorsIn('userDeletion', 'password');

        $upcoming->update(['status' => 'CANCELLED']);
        $this->close($client)->assertSessionHasNoErrors();
        $this->assertTrue($client->refresh()->isAnonymized());

        $owner = User::factory()->create();
        Space::factory()->for($owner, 'owner')->create();
        $this->close($owner)->assertSessionHasErrorsIn('userDeletion', 'password');

        $admin = $this->userWithRole('admin');
        $this->close($admin)->assertSessionHasErrorsIn('userDeletion', 'password');
        $this->userWithRole('admin');
        $this->close($admin)->assertSessionHasNoErrors();
        $this->assertModelMissing($admin);
    }

    public function test_admins_can_erase_the_data_of_someone_else(): void
    {
        $user = User::factory()->create();
        $reservation = Reservation::factory()->for($user)->paid()->create(['start_datetime' => now()->addWeek()]);
        $this->actingAs($this->userWithRole('admin'));

        Livewire::test(EditUser::class, ['record' => $user->id])->callAction('closeAccount')->assertNotified('Les données n\'ont pas été effacées');
        $this->assertFalse($user->refresh()->isAnonymized());

        $reservation->update(['status' => 'CANCELLED']);
        Livewire::test(EditUser::class, ['record' => $user->id])->callAction('closeAccount')->assertNotified('Données personnelles effacées');
        $this->assertTrue($user->refresh()->isAnonymized());

        $this->get("/admin/users/{$user->id}/edit")->assertForbidden();
        $this->get("/admin/users/{$user->id}")->assertOk()->assertDontSee('Effacer les données');

        Livewire::test(EditUser::class, ['record' => auth()->id()])->assertActionHidden('closeAccount');
    }

    public function test_accounts_created_by_admins_receive_a_verification_email(): void
    {
        Notification::fake();
        $this->actingAs($this->userWithRole('admin'));

        foreach (['a@example.com' => null, 'b@example.com' => now()->toDateTimeString()] as $email => $verifiedAt) {
            Livewire::test(CreateUser::class)
                ->fillForm(['firstname' => 'A', 'lastname' => 'B', 'email' => $email, 'password' => 'password', 'status' => 'ACTIVE', 'email_verified_at' => $verifiedAt])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        Notification::assertSentTo(User::firstWhere('email', 'a@example.com'), VerifyEmail::class);
        Notification::assertNotSentTo(User::firstWhere('email', 'b@example.com'), VerifyEmail::class);
        $this->assertTrue(User::firstWhere('email', 'b@example.com')->hasVerifiedEmail());
    }

    private function close(User $user): TestResponse
    {
        return $this->actingAs($user)->from('/profile')->delete('/profile', ['password' => 'password']);
    }
}
