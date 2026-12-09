<?php

namespace Tests\Feature;

use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A1: pelacakan progres menonton video & pencegahan skip (PRD §10.3).
 */
class VideoProgressTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_user_sees_progress_tracker_with_youtube_js_api_while_guest_and_staff_do_not(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $superAdmin = User::factory()->superAdmin()->create();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'duration_seconds' => 300,
        ]);

        // Guest tidak melihat panel progres dan ditolak (401) saat POST progres
        $this->get(route('materials.show', $material))
            ->assertOk()
            ->assertDontSee('dusk="video-progress-panel"', false);

        $this->postJson(route('materials.progress.update', $material), [
            'watched_seconds' => 10,
        ])->assertUnauthorized();

        $this->actingAs($user)
            ->get(route('materials.show', $material))
            ->assertOk()
            ->assertSee('dusk="video-progress-panel"', false)
            ->assertSee('dusk="video-rewind-button"', false)
            ->assertSee('dusk="video-restart-button"', false)
            ->assertSee('Mundur 10 detik')
            ->assertSee('Ulang dari awal')
            ->assertSee('enablejsapi=1')
            ->assertSee('Progres Menonton')
            ->assertSee('0%');

        foreach ([$admin, $superAdmin] as $staff) {
            $this->actingAs($staff)
                ->get(route('materials.show', $material))
                ->assertOk()
                ->assertDontSee('dusk="video-progress-panel"', false);

            $this->actingAs($staff)
                ->postJson(route('materials.progress.update', $material), [
                    'watched_seconds' => 10,
                ])
                ->assertForbidden();
        }
    }

    public function test_skipping_ahead_is_clamped_and_does_not_unlock_quiz(): void
    {
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'duration_seconds' => 600,
        ]);
        $quiz = Quiz::factory()->withQuestions(2, 2)->create([
            'material_id' => $material->id,
            'created_by' => $material->admin_id,
        ]);

        // Buka halaman materi agar sesi mulai menonton tercatat.
        $this->actingAs($user)->get(route('materials.show', $material))->assertOk();

        // Langsung loncat ke detik 600 (skip instan) -> ditahan server & belum selesai.
        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $material), [
                'watched_seconds' => 600,
                'duration_seconds' => 600,
                'ended' => true,
            ])
            ->assertOk()
            ->assertJson([
                'completed' => false,
                'skipped' => true,
                'quiz_unlocked' => false,
            ]);

        $progress = MaterialProgress::where('user_id', $user->id)
            ->where('material_id', $material->id)
            ->firstOrFail();

        $this->assertNull($progress->completed_at);
        $this->assertLessThan(60, $progress->max_watched_seconds);

        // Kuis masih terkunci.
        $this->actingAs($user)
            ->get(route('quizzes.show', $quiz))
            ->assertRedirect(route('materials.show', $material))
            ->assertSessionHas('error');

        // Reopen halaman 15 menit kemudian tetap tidak boleh langsung skip ke detik 600.
        $this->travel(15)->minutes();
        $this->actingAs($user)->get(route('materials.show', $material))->assertOk();

        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $material), [
                'watched_seconds' => 600,
                'duration_seconds' => 600,
                'ended' => true,
            ])
            ->assertOk()
            ->assertJson([
                'completed' => false,
                'skipped' => true,
            ]);
    }

    public function test_watching_video_normally_to_end_marks_completed_and_unlocks_quiz(): void
    {
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'duration_seconds' => 100,
        ]);
        $quiz = Quiz::factory()->withQuestions(2, 2)->create([
            'material_id' => $material->id,
            'created_by' => $material->admin_id,
        ]);

        $this->actingAs($user)->get(route('materials.show', $material))->assertOk();

        // Menonton 40 detik secara wajar.
        $this->travel(40)->seconds();
        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $material), [
                'watched_seconds' => 40,
                'duration_seconds' => 100,
            ])
            ->assertOk()
            ->assertJson([
                'max_watched_seconds' => 40,
                'percent' => 40,
                'completed' => false,
                'skipped' => false,
                'quiz_unlocked' => false,
            ]);

        // Rewind ke detik 15 tidak boleh mengurangi max_watched_seconds dan bukan dianggap skip.
        $this->travel(5)->seconds();
        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $material), [
                'watched_seconds' => 15,
                'duration_seconds' => 100,
            ])
            ->assertOk()
            ->assertJson([
                'max_watched_seconds' => 40,
                'completed' => false,
                'skipped' => false,
            ]);

        // Mencoba mempercepat 2x (hanya 10 detik nyata berlalu tapi lapor +35 detik ke detik 75) -> ditahan!
        $this->travel(10)->seconds();
        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $material), [
                'watched_seconds' => 75,
                'duration_seconds' => 100,
            ])
            ->assertOk()
            ->assertJson([
                'max_watched_seconds' => 60,
                'completed' => false,
                'skipped' => true,
            ]);

        // Menonton sisa video secara normal (1x) hingga selesai (detik 100).
        $this->travel(45)->seconds();
        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $material), [
                'watched_seconds' => 100,
                'duration_seconds' => 100,
                'ended' => true,
            ])
            ->assertOk()
            ->assertJson([
                'max_watched_seconds' => 100,
                'percent' => 100,
                'completed' => true,
                'just_completed' => true,
                'skipped' => false,
                'quiz_unlocked' => true,
                'rating_unlocked' => false,
            ]);

        $this->assertTrue($user->hasCompletedMaterial($material));

        // Kuis sekarang langsung terbuka!
        $this->actingAs($user)
            ->get(route('quizzes.show', $quiz))
            ->assertOk();
    }

    public function test_completing_video_without_quiz_unlocks_rating_flag(): void
    {
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create([
            'is_published' => true,
            'duration_seconds' => 60,
        ]);

        $this->actingAs($user)->get(route('materials.show', $material))->assertOk();

        $this->travel(60)->seconds();
        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $material), [
                'watched_seconds' => 60,
                'duration_seconds' => 60,
                'ended' => true,
            ])
            ->assertOk()
            ->assertJson([
                'completed' => true,
                'quiz_unlocked' => false,
                'rating_unlocked' => true,
            ]);
    }

    public function test_progress_endpoint_validates_input_and_rejects_unpublished_material(): void
    {
        $user = User::factory()->create();
        $published = LearningMaterial::factory()->create(['is_published' => true]);
        $unpublished = LearningMaterial::factory()->unpublished()->create();

        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $published), [
                'watched_seconds' => -10,
                'duration_seconds' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['watched_seconds', 'duration_seconds']);

        $this->actingAs($user)
            ->postJson(route('materials.progress.update', $unpublished), [
                'watched_seconds' => 10,
            ])
            ->assertNotFound();
    }
}
