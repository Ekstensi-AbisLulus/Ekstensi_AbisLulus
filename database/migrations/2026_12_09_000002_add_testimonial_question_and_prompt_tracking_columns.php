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
            // Di MySQL index unik user_id dipakai foreign key user_id, jadi foreign key
            // dilepas dulu, index unik dihapus, lalu foreign key dipasang kembali.
            $table->dropForeign(['user_id']);
            $table->dropUnique(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->dropConstrainedForeignId('testimonial_question_id');
        });
    }
};
