<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A reservation can only be invoiced once, even if Stripe notifies us twice.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->unique('reservation_id');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->index('stripe_payment_intent_id');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['stripe_payment_intent_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            // MySQL needs an index for the foreign key before the unique one is dropped
            $table->index('reservation_id');
            $table->dropUnique(['reservation_id']);
        });
    }
};
