<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('career_events', function (Blueprint $table) {
            $table->dateTime('registration_closes_at')->nullable()->after('end_at');
            // Disimpan ter-hash (cast "hashed" di model CareerEvent).
            $table->string('checkin_code')->nullable()->after('capacity');
            $table->string('checkout_code')->nullable()->after('checkin_code');
            $table->unsignedSmallInteger('checkin_window_minutes')->default(15)->after('checkout_code');
            $table->unsignedSmallInteger('checkout_window_minutes')->default(10)->after('checkin_window_minutes');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('career_events', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'registration_closes_at',
                'checkin_code',
                'checkout_code',
                'checkin_window_minutes',
                'checkout_window_minutes',
            ]);
        });
    }
};
