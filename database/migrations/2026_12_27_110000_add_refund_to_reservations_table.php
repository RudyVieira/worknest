<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dateTime('cancelled_at')->nullable()->after('paid_at');
            $table->string('stripe_refund_id')->nullable()->after('cancelled_at');
            $table->string('refund_status', 20)->nullable()->after('stripe_refund_id');
            $table->decimal('refunded_amount', 8, 2)->default(0)->after('refund_status');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['cancelled_at', 'stripe_refund_id', 'refund_status', 'refunded_amount']);
        });
    }
};
