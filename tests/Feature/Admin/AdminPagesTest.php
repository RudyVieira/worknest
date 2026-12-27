<?php

namespace Tests\Feature\Admin;

use App\Models\EquipmentType;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Space;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    public function test_admin_can_open_every_page(): void
    {
        $admin = $this->userWithRole('admin');
        $space = Space::factory()->for($admin, 'owner')->create();
        $equipment = EquipmentType::factory()->create();
        $space->equipmentTypes()->attach($equipment, ['quantity' => 2]);
        $reservation = Reservation::factory()->paid()->create(['space_id' => $space->id]);
        $invoice = Invoice::factory()->create(['reservation_id' => $reservation->id]);

        $urls = [
            '/admin',
            '/admin/spaces', '/admin/spaces/create', "/admin/spaces/{$space->id}", "/admin/spaces/{$space->id}/edit",
            '/admin/users', '/admin/users/create', "/admin/users/{$admin->id}", "/admin/users/{$admin->id}/edit",
            '/admin/equipment-types', '/admin/equipment-types/create', "/admin/equipment-types/{$equipment->id}", "/admin/equipment-types/{$equipment->id}/edit",
            '/admin/bookings',
            '/admin/invoices', "/admin/invoices/{$invoice->id}",
        ];

        foreach ($urls as $url) {
            $this->assertSame(200, $this->actingAs($admin)->get($url)->status(), $url);
        }
    }

    public function test_clients_and_guests_cannot_open_the_panel(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->actingAs($this->userWithRole('user'))->get('/admin')->assertForbidden();
    }
}
