<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('testimonials', function (Blueprint $table) {
            $table->foreignId('testimonial_question_id')
                ->nullable()
                ->after('user_id')
                ->constrained('testimonial_questions')
                ->nullOnDelete();
            $table->unique('user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('testimonial_prompt_dismissed_at_count')
                ->nullable()
                ->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('testimonial_prompt_dismissed_at_count');
        });

        Schema::table('testimonials', function (Blueprint $table) {
            $table->dropUnique(['user_id']);
            $table->dropConstrainedForeignId('testimonial_question_id');
        });
    }
};
