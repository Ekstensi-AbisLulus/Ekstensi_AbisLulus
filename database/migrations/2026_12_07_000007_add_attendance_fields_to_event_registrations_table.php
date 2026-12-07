<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_registrations', function (Blueprint $table) {
            $table->dateTime('joined_at')->nullable();
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('checked_out_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
        });

        Schema::table('event_registrations', function (Blueprint $table) {
            $table->enum('status', ['registered', 'cancelled', 'attended', 'absent'])->default('registered')->change();
        });
    }

    public function down(): void
    {
        DB::table('event_registrations')->where('status', 'absent')->update(['status' => 'registered']);

        Schema::table('event_registrations', function (Blueprint $table) {
            $table->enum('status', ['registered', 'cancelled', 'attended'])->default('registered')->change();
        });

        Schema::table('event_registrations', function (Blueprint $table) {
            $table->dropColumn(['joined_at', 'checked_in_at', 'checked_out_at', 'cancelled_at']);
        });
    }
};
