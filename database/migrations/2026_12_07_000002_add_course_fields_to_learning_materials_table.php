<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_materials', function (Blueprint $table) {
            // Nullable: materi lama tanpa kursus tetap tampil normal.
            $table->foreignId('course_id')->nullable()->after('admin_id')->constrained('courses')->nullOnDelete();
            $table->integer('sort_order')->default(0)->after('course_id');
            // Durasi video (detik) yang diisi admin.
            $table->unsignedInteger('duration_seconds')->nullable()->after('video_url');
            $table->softDeletes();
            $table->index(['course_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::table('learning_materials', function (Blueprint $table) {
            $table->dropForeign(['course_id']);
            $table->dropIndex(['course_id', 'sort_order']);
        });

        Schema::table('learning_materials', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn(['course_id', 'sort_order', 'duration_seconds']);
        });
    }
};
