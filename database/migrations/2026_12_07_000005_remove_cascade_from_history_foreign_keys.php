<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat (attempt kuis, ulasan, pendaftaran event) tidak boleh ikut terhapus
 * bila konten induknya dihapus permanen. Konten induk kini memakai soft delete.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string, 2: string}> tabel, kolom, tabel induk */
    private array $keys = [
        ['quiz_attempts', 'quiz_id', 'quizzes'],
        ['learning_reviews', 'material_id', 'learning_materials'],
        ['event_registrations', 'event_id', 'career_events'],
    ];

    public function up(): void
    {
        foreach ($this->keys as [$tableName, $column, $parent]) {
            Schema::table($tableName, function (Blueprint $table) use ($column, $parent) {
                $table->dropForeign([$column]);
                $table->foreign($column)->references('id')->on($parent);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->keys as [$tableName, $column, $parent]) {
            Schema::table($tableName, function (Blueprint $table) use ($column, $parent) {
                $table->dropForeign([$column]);
                $table->foreign($column)->references('id')->on($parent)->cascadeOnDelete();
            });
        }
    }
};
