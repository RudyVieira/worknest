<?php

namespace Tests\Feature\Security;

use App\Filament\Resources\Bookings\Pages\ListBookings;
use App\Filament\Resources\EquipmentTypes\Pages\ListEquipmentTypes;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Spaces\Pages\EditSpace;
use App\Filament\Resources\Spaces\Pages\ListSpaces;
use App\Models\EquipmentType;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class OwnerIsolationTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private User $owner;

    private Space $ownSpace;

    private Space $otherSpace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->userWithRole('owner');
        $this->ownSpace = Space::factory()->for($this->owner, 'owner')->create();
        $this->otherSpace = Space::factory()->create();

        $this->actingAs($this->owner);
    }

    public function test_owner_only_lists_their_own_spaces(): void
    {
        Livewire::test(ListSpaces::class)
            ->assertCanSeeTableRecords([$this->ownSpace])
            ->assertCanNotSeeTableRecords([$this->otherSpace]);
    }

    public function test_owner_only_lists_reservations_and_invoices_of_their_spaces(): void
    {
        $own = Reservation::factory()->paid()->create(['space_id' => $this->ownSpace->id]);
        $other = Reservation::factory()->paid()->create(['space_id' => $this->otherSpace->id]);
        $ownInvoice = Invoice::factory()->create(['reservation_id' => $own->id]);
        $otherInvoice = Invoice::factory()->create(['reservation_id' => $other->id]);

        Livewire::test(ListBookings::class)
            ->assertCanSeeTableRecords([$own])
            ->assertCanNotSeeTableRecords([$other]);

        Livewire::test(ListInvoices::class)
            ->assertCanSeeTableRecords([$ownInvoice])
            ->assertCanNotSeeTableRecords([$otherInvoice]);
    }

    public function test_owner_cannot_open_the_space_of_another_owner(): void
    {
        $this->get("/admin/spaces/{$this->otherSpace->id}")->assertNotFound();
        $this->get("/admin/spaces/{$this->otherSpace->id}/edit")->assertNotFound();
    }

    public function test_owner_cannot_bulk_delete_spaces(): void
    {
        Livewire::test(ListSpaces::class)->assertTableBulkActionHidden('delete');

        $this->assertFalse($this->owner->can('deleteAny', Space::class));
    }

    public function test_owner_cannot_give_their_space_to_someone_else(): void
    {
        $stranger = User::factory()->create();

        Livewire::test(EditSpace::class, ['record' => $this->ownSpace->id])
            ->set('data.owner_id', $stranger->id)
            ->call('save');

        $this->assertSame($this->owner->id, $this->ownSpace->refresh()->owner_id);
        $this->assertFalse($stranger->refresh()->hasRole('owner'));
    }

    public function test_reservations_can_be_sorted_and_searched_by_client(): void
    {
        $client = User::factory()->create(['firstname' => 'Zoé', 'lastname' => 'Martin']);
        $reservation = Reservation::factory()->create(['space_id' => $this->ownSpace->id, 'user_id' => $client->id]);
        $other = Reservation::factory()->create(['space_id' => $this->ownSpace->id, 'user_id' => User::factory()->create(['firstname' => 'Paul', 'lastname' => 'Durand'])->id]);

        Livewire::test(ListBookings::class)
            ->sortTable('user.name')
            ->assertCanSeeTableRecords([$other, $reservation], inOrder: true)
            ->searchTable('Martin')
            ->assertCanSeeTableRecords([$reservation])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_owner_can_use_shared_equipment_types_but_not_change_them(): void
    {
        $type = EquipmentType::factory()->create(['name' => 'Écran 4K']);

        $this->get('/admin/equipment-types')->assertOk()->assertSee('Écran 4K');
        $this->get('/admin/equipment-types/create')->assertForbidden();
        $this->get("/admin/equipment-types/{$type->id}/edit")->assertForbidden();
        Livewire::test(ListEquipmentTypes::class)->assertActionHidden(TestAction::make('delete')->table()->bulk());

        // They still choose the equipment of their own spaces
        Livewire::test(EditSpace::class, ['record' => $this->ownSpace->id])
            ->fillForm(['space_equipment' => [['equipment_type_id' => $type->id, 'quantity' => 3]]])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(3, $this->ownSpace->equipmentTypes()->sole()->pivot->quantity);
    }
}
