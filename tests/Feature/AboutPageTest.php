<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman Tentang Kami: isi dari PRD §0–§3 dan §14.
 */
class AboutPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_guest_sees_about_content_from_prd(): void
    {
        $this->get(route('about'))
            ->assertOk()
            ->assertDontSee('Segera hadir')
            ->assertSee('E-Learning &amp; Career Mentoring', false)
            ->assertSee('SDG 8 · Target 8.6')
            ->assertSee('19,44%')
            ->assertSee('24,84%')
            ->assertSee('Kuesioner 33 responden')
            ->assertSee('Semua layanan utama gratis, tanpa transaksi pembayaran.')
            ->assertSee('Tim Ekstensi')
            ->assertSeeInOrder(['Fulca Liya Rufaidah', 'Oktavia Rosa Laili', 'Muhammad Fakhri Abdullah', 'Muhammad Aqeel Jabbar'])
            ->assertSee(route('register'), false)
            ->assertSee('Daftar Gratis');
    }

    public function test_out_of_scope_and_private_data_are_not_shown(): void
    {
        $this->get(route('about'))
            ->assertDontSee('Sertifikat')
            ->assertDontSee('Lowongan')
            ->assertDontSee('102022580003');
    }

    public function test_logged_in_user_gets_learning_cta(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('about'))
            ->assertOk()
            ->assertDontSee('Daftar Gratis')
            ->assertSee('Jelajahi E-Learning');
    }
}
