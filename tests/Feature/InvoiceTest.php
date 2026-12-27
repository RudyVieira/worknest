<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Services\InvoiceIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsersWithRoles;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use CreatesUsersWithRoles, RefreshDatabase;

    private InvoiceIssuer $issuer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-30 10:00:00');
        $this->issuer = app(InvoiceIssuer::class);
    }

    public function test_documents_are_numbered_without_gaps_for_each_year(): void
    {
        $reservations = Reservation::factory(3)->paid()->create();

        $this->assertSame('F-2026-000001', $this->issuer->invoice($reservations[0])->number);
        $this->assertSame('F-2026-000001', $this->issuer->invoice($reservations[0])->number); // not issued twice
        $this->assertSame('F-2026-000002', $this->issuer->invoice($reservations[1])->number);
        $this->assertSame('A-2026-000001', $this->issuer->creditNote($reservations[0])->number);

        $this->travelTo('2027-01-02');
        $this->assertSame('F-2027-000001', $this->issuer->invoice($reservations[2])->number);
        $this->assertNull($this->issuer->creditNote(Reservation::factory()->pending()->create()));
    }

    public function test_vat_is_included_in_the_price(): void
    {
        $invoice = new Invoice(['amount' => 19.99, 'vat_rate' => 20]);
        $this->assertSame([16.66, 3.33], [$invoice->amountWithoutVat(), $invoice->vatAmount()]);

        $creditNote = new Invoice(['amount' => -19.99, 'vat_rate' => 20]);
        $this->assertSame([-16.66, -3.33], [$creditNote->amountWithoutVat(), $creditNote->vatAmount()]);

        $exempt = new Invoice(['amount' => 80, 'vat_rate' => 0]);
        $this->assertSame([80.0, 0.0], [$exempt->amountWithoutVat(), $exempt->vatAmount()]);
    }

    public function test_an_issued_invoice_never_changes(): void
    {
        config(['invoicing.seller' => ['name' => 'WorkNest SAS', 'siret' => null]]);
        $reservation = Reservation::factory()->paid()->create();
        $invoice = $this->issuer->invoice($reservation);
        $html = $this->html($invoice);

        $this->assertStringContainsString('WorkNest SAS', $html);
        $this->assertStringContainsString(e($reservation->user->name), $html);
        $this->assertStringNotContainsString('SIRET', $html);

        config(['invoicing.seller' => ['name' => 'Autre'], 'invoicing.vat_rate' => 10]);
        $reservation->user->update(['firstname' => 'Nouveau']);
        $reservation->space->update(['name' => 'Renommé']);

        $this->assertSame($html, $this->html($invoice->fresh()));
    }

    public function test_a_credit_note_refers_to_the_invoice(): void
    {
        $reservation = Reservation::factory()->paid()->create(['total_price' => 80]);
        $invoice = $this->issuer->invoice($reservation);
        $creditNote = $this->issuer->creditNote($reservation);

        $this->assertSame('-80.00', $creditNote->fresh()->amount);
        $this->assertStringContainsString("Annule la facture n° {$invoice->number}", $this->html($creditNote));

        $this->actingAs($reservation->user)->get("/reservations/{$reservation->id}")
            ->assertSee(route('invoices.pdf', $invoice))
            ->assertSee(route('invoices.pdf', $creditNote));
    }

    public function test_only_the_customer_the_owner_and_admins_can_download_it(): void
    {
        $owner = $this->userWithRole('owner');
        $reservation = Reservation::factory()->paid()->create(['space_id' => Space::factory()->for($owner, 'owner')]);
        $invoice = $this->issuer->invoice($reservation);
        $url = "/invoices/{$invoice->id}/pdf";

        $this->get($url)->assertRedirect('/login');

        foreach ([$reservation->user, $owner, $this->userWithRole('admin')] as $user) {
            $response = $this->actingAs($user)->get($url)
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertDownload("{$invoice->number}.pdf");
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }

        foreach ([User::factory()->create(), $this->userWithRole('owner')] as $stranger) {
            $this->actingAs($stranger)->get($url)->assertForbidden();
        }
    }

    public function test_customer_names_are_escaped(): void
    {
        $reservation = Reservation::factory()->paid()->create();
        $reservation->user->update(['lastname' => '<img src="file:///etc/passwd">']);

        $this->assertStringNotContainsString('<img', $this->html($this->issuer->invoice($reservation->fresh())));
    }

    private function html(Invoice $invoice): string
    {
        return view('invoices.pdf', ['invoice' => $invoice])->render();
    }
}
