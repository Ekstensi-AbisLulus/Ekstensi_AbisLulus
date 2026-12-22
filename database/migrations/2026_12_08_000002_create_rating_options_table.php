<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rating_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rating_question_id')->constrained('rating_questions')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->string('label', 150);
            $table->boolean('is_top_recommendation')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rating_options');
    }
};
