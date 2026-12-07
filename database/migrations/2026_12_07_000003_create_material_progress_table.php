<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('material_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Tanpa cascade: materi memakai soft delete, progres harus tetap ada.
            $table->foreignId('material_id')->constrained('learning_materials');
            $table->unsignedInteger('max_watched_seconds')->default(0);
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'material_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('material_progress');
    }
};
