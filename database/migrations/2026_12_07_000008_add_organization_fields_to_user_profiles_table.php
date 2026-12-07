<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan: linkedin_url sudah ada sejak migration create_user_profiles_table,
 * jadi tidak ditambahkan lagi di sini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->enum('organization_type', ['organisasi', 'komunitas'])->nullable()->after('institution');
            $table->string('organization_name', 150)->nullable()->after('organization_type');
            $table->text('organization_description')->nullable()->after('organization_name');
            $table->string('instagram_url', 2048)->nullable()->after('linkedin_url');
            $table->string('website_url', 2048)->nullable()->after('instagram_url');
            $table->string('join_url', 2048)->nullable()->after('website_url');
        });
    }

    public function down(): void
    {
        Schema::table('user_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'organization_type',
                'organization_name',
                'organization_description',
                'instagram_url',
                'website_url',
                'join_url',
            ]);
        });
    }
};
