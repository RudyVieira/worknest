<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->string('prefix', 20)->primary();
            $table->unsignedInteger('last_number');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('type', 20)->default('INVOICE')->after('id');
            $table->string('number', 30)->nullable()->unique()->after('type');
            $table->decimal('vat_rate', 5, 2)->default(0)->after('amount');
            $table->json('details')->nullable()->after('vat_rate');
            $table->dropColumn('invoice_pdf_url'); // never filled: the PDF is made from "details"

            // A refunded reservation has an invoice and a credit note
            $table->unique(['reservation_id', 'type']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['reservation_id']);
        });

        $this->completeExistingInvoices();

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('number', 30)->nullable(false)->change();
            $table->json('details')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        DB::table('invoices')->where('type', '!=', 'INVOICE')->delete();

        Schema::table('invoices', function (Blueprint $table) {
            // Added first: MySQL needs an index for the foreign key at all times
            $table->unique('reservation_id');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['reservation_id', 'type']);
            $table->dropUnique(['number']);
            $table->dropColumn(['type', 'number', 'vat_rate', 'details']);
            $table->string('invoice_pdf_url')->nullable()->after('amount');
        });

        Schema::dropIfExists('invoice_sequences');
    }

    private function completeExistingInvoices(): void
    {
        $sequences = [];

        $invoices = DB::table('invoices')
            ->join('users', 'users.id', '=', 'invoices.user_id')
            ->leftJoin('reservations', 'reservations.id', '=', 'invoices.reservation_id')
            ->leftJoin('spaces', 'spaces.id', '=', 'reservations.space_id')
            ->orderBy('invoices.created_at')
            ->orderBy('invoices.id')
            ->get([
                'invoices.id', 'invoices.created_at', 'users.firstname', 'users.lastname', 'users.email', 'spaces.name as space',
                'reservations.start_datetime', 'reservations.end_datetime', 'reservations.number_of_people', 'reservations.paid_at',
            ]);

        foreach ($invoices as $invoice) {
            $prefix = 'F-'.Carbon::parse($invoice->created_at ?? now())->year;
            $sequences[$prefix] = ($sequences[$prefix] ?? 0) + 1;

            DB::table('invoices')->where('id', $invoice->id)->update([
                'number' => sprintf('%s-%06d', $prefix, $sequences[$prefix]),
                'vat_rate' => config('invoicing.vat_rate'),
                'details' => json_encode([
                    'seller' => array_filter(config('invoicing.seller')),
                    'customer' => ['name' => "{$invoice->firstname} {$invoice->lastname}", 'email' => $invoice->email],
                    'space' => $invoice->space,
                    'starts_at' => $invoice->start_datetime,
                    'ends_at' => $invoice->end_datetime,
                    'people' => $invoice->number_of_people,
                    'paid_at' => $invoice->paid_at,
                ]),
            ]);
        }

        foreach ($sequences as $prefix => $last) {
            DB::table('invoice_sequences')->insert(['prefix' => $prefix, 'last_number' => $last]);
        }
    }
};
