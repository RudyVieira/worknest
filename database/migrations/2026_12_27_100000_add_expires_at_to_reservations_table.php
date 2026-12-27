<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dateTime('expires_at')->nullable()->after('status');
            $table->index(['status', 'expires_at']);
        });

        // Reservations already waiting get the full delay, starting now
        DB::table('reservations')->where('status', 'PENDING')->update([
            'expires_at' => now()->addMinutes(config('booking.payment_delay')),
        ]);
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn('expires_at');
        });
    }
};
