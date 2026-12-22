<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_reviews', function (Blueprint $table) {
            $table->foreignId('rating_option_id')
                ->nullable()
                ->after('rating')
                ->constrained('rating_options')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('learning_reviews', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rating_option_id');
        });
    }
};
