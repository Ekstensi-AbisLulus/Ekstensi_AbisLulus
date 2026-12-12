<?php

namespace Tests\Feature\SuperAdmin;

use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\EventRegistration;
use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminDeleteTest extends TestCase
{
    use RefreshDatabase;

    private const ONE_PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('public');
    }

    private static function fakeAvatar(string $name = 'avatar.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            (string) base64_decode(self::ONE_PIXEL_PNG_BASE64, true)
        );
    }

    public function test_index_and_show_render_delete_confirmation_modal_with_counts_and_deactivate_link(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create(['name' => 'Rina Kartika']);
        $admin->profile()->create();

        Course::factory()->create(['admin_id' => $admin->id]);
        $trashedCourse = Course::factory()->create(['admin_id' => $admin->id]);
        $trashedCourse->delete();

        $material = LearningMaterial::factory()->create(['admin_id' => $admin->id]);
        Quiz::factory()->create(['created_by' => $admin->id, 'material_id' => $material->id]);
        CareerEvent::factory()->create(['admin_id' => $admin->id]);

        foreach ([route('super-admin.admins.index'), route('super-admin.admins.show', $admin)] as $url) {
            $this->actingAs($superAdmin)
                ->get($url)
                ->assertOk()
                ->assertSee('dusk="delete-modal-'.$admin->id.'"', false)
                ->assertSee("Hapus akun 'Rina Kartika'?", false)
                ->assertSee('Konten dipindahkan ke akunmu dan nama pengunggahnya ikut berubah.')
                ->assertSee('Kursus: <strong>2</strong>', false)
                ->assertSee('Materi: <strong>1</strong>', false)
                ->assertSee('Kuis: <strong>1</strong>', false)
                ->assertSee('Kegiatan: <strong>1</strong>', false)
                ->assertSee('Untuk mencabut akses sementara, nonaktifkan saja akunnya')
                ->assertSee(route('super-admin.admins.edit', $admin), false)
                ->assertSee('data-bs-dismiss="modal"', false);
        }
    }

    public function test_super_admin_can_delete_admin_without_content_and_account_cannot_login_anymore(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create([
            'email' => 'hapus.kosong@abislulus.test',
            'password' => 'password123',
        ]);
        $admin->profile()->create();

        $this->actingAs($superAdmin)
            ->delete(route('super-admin.admins.destroy', $admin))
            ->assertRedirect(route('super-admin.admins.index'))
            ->assertSessionHas('success', 'Akun admin berhasil dihapus. 0 konten dipindahkan ke akunmu.');

        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
        $this->assertDatabaseMissing('user_profiles', ['user_id' => $admin->id]);

        $this->post(route('logout'));

        $this->post('/login', [
            'email' => 'hapus.kosong@abislulus.test',
            'password' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_deleting_admin_moves_all_four_content_types_including_soft_deleted_and_preserves_user_history(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $admin->profile()->create();
        $learner = User::factory()->create();

        // 4 jenis konten: masing-masing 1 aktif + 1 soft-deleted (total 8 konten).
        $activeCourse = Course::factory()->create(['admin_id' => $admin->id]);
        $trashedCourse = Course::factory()->create(['admin_id' => $admin->id]);
        $trashedCourse->delete();

        $activeMaterial = LearningMaterial::factory()->create([
            'admin_id' => $admin->id,
            'course_id' => $activeCourse->id,
        ]);
        $trashedMaterial = LearningMaterial::factory()->create([
            'admin_id' => $admin->id,
            'course_id' => $activeCourse->id,
        ]);
        $trashedMaterial->delete();

        $activeQuiz = Quiz::factory()->create([
            'created_by' => $admin->id,
            'material_id' => $activeMaterial->id,
        ]);
        $trashedQuiz = Quiz::factory()->create([
            'created_by' => $admin->id,
            'material_id' => $trashedMaterial->id,
        ]);
        $trashedQuiz->delete();

        $activeEvent = CareerEvent::factory()->create(['admin_id' => $admin->id]);
        $trashedEvent = CareerEvent::factory()->create(['admin_id' => $admin->id]);
        $trashedEvent->delete();

        // Riwayat pengguna lain (ulasan, pendaftaran, percobaan kuis) harus tetap utuh.
        $review = LearningReview::factory()->create([
            'user_id' => $learner->id,
            'material_id' => $activeMaterial->id,
            'rating' => 5,
            'review_text' => 'Materi sangat membantu!',
        ]);

        $registration = EventRegistration::create([
            'user_id' => $learner->id,
            'event_id' => $activeEvent->id,
            'status' => RegistrationStatus::Registered,
            'registered_at' => now(),
        ]);

        $attempt = QuizAttempt::create([
            'user_id' => $learner->id,
            'quiz_id' => $activeQuiz->id,
            'score' => 80,
            'correct_count' => 4,
            'incorrect_count' => 1,
            'started_at' => now()->subMinutes(5),
            'completed_at' => now(),
        ]);

        $this->actingAs($superAdmin)
            ->delete(route('super-admin.admins.destroy', $admin))
            ->assertRedirect(route('super-admin.admins.index'))
            ->assertSessionHas('success', 'Akun admin berhasil dihapus. 8 konten dipindahkan ke akunmu.');

        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
        $this->assertDatabaseMissing('user_profiles', ['user_id' => $admin->id]);

        // Semua konten aktif pindah ke super admin & tetap aktif.
        $this->assertSame($superAdmin->id, $activeCourse->fresh()->admin_id);
        $this->assertFalse($activeCourse->fresh()->trashed());

        $this->assertSame($superAdmin->id, $activeMaterial->fresh()->admin_id);
        $this->assertFalse($activeMaterial->fresh()->trashed());

        $this->assertSame($superAdmin->id, $activeQuiz->fresh()->created_by);
        $this->assertFalse($activeQuiz->fresh()->trashed());

        $this->assertSame($superAdmin->id, $activeEvent->fresh()->admin_id);
        $this->assertFalse($activeEvent->fresh()->trashed());

        // Semua konten yang sudah di-soft-delete juga pindah ke super admin & tetap berstatus soft-deleted.
        $trashedCourseFresh = Course::withTrashed()->findOrFail($trashedCourse->id);
        $this->assertSame($superAdmin->id, $trashedCourseFresh->admin_id);
        $this->assertTrue($trashedCourseFresh->trashed());

        $trashedMaterialFresh = LearningMaterial::withTrashed()->findOrFail($trashedMaterial->id);
        $this->assertSame($superAdmin->id, $trashedMaterialFresh->admin_id);
        $this->assertTrue($trashedMaterialFresh->trashed());

        $trashedQuizFresh = Quiz::withTrashed()->findOrFail($trashedQuiz->id);
        $this->assertSame($superAdmin->id, $trashedQuizFresh->created_by);
        $this->assertTrue($trashedQuizFresh->trashed());

        $trashedEventFresh = CareerEvent::withTrashed()->findOrFail($trashedEvent->id);
        $this->assertSame($superAdmin->id, $trashedEventFresh->admin_id);
        $this->assertTrue($trashedEventFresh->trashed());

        // Ulasan, pendaftaran, dan nilai pengguna lain tetap utuh.
        $this->assertDatabaseHas('learning_reviews', [
            'id' => $review->id,
            'user_id' => $learner->id,
            'material_id' => $activeMaterial->id,
            'rating' => 5,
            'review_text' => 'Materi sangat membantu!',
        ]);
        $this->assertDatabaseHas('event_registrations', [
            'id' => $registration->id,
            'user_id' => $learner->id,
            'event_id' => $activeEvent->id,
            'status' => RegistrationStatus::Registered->value,
        ]);
        $this->assertDatabaseHas('quiz_attempts', [
            'id' => $attempt->id,
            'user_id' => $learner->id,
            'quiz_id' => $activeQuiz->id,
            'correct_count' => 4,
            'incorrect_count' => 1,
        ]);
    }

    public function test_deleting_admin_deletes_avatar_file_database_sessions_and_password_reset_tokens(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $otherUser = User::factory()->create(['email' => 'lain@abislulus.test']);
        $admin = User::factory()->admin()->create(['email' => 'foto.admin@abislulus.test']);

        $avatarPath = self::fakeAvatar('admin-avatar.png')->store('avatars', 'public');
        $admin->profile()->create(['avatar_path' => $avatarPath]);
        Storage::disk('public')->assertExists($avatarPath);

        DB::table('password_reset_tokens')->insert([
            ['email' => $admin->email, 'token' => 'token-admin', 'created_at' => now()],
            ['email' => $otherUser->email, 'token' => 'token-other', 'created_at' => now()],
        ]);

        DB::table('sessions')->insert([
            [
                'id' => 'sess-delete-admin',
                'user_id' => $admin->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => 'a:0:{}',
                'last_activity' => time(),
            ],
            [
                'id' => 'sess-keep-other',
                'user_id' => $otherUser->id,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => 'a:0:{}',
                'last_activity' => time(),
            ],
        ]);

        config(['session.driver' => 'database']);

        try {
            $this->actingAs($superAdmin)
                ->delete(route('super-admin.admins.destroy', $admin))
                ->assertRedirect(route('super-admin.admins.index'))
                ->assertSessionHas('success', 'Akun admin berhasil dihapus. 0 konten dipindahkan ke akunmu.');
        } finally {
            config(['session.driver' => 'array']);
        }

        Storage::disk('public')->assertMissing($avatarPath);
        $this->assertDatabaseMissing('sessions', ['id' => 'sess-delete-admin']);
        $this->assertDatabaseHas('sessions', ['id' => 'sess-keep-other']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $otherUser->email]);
    }

    public function test_non_admin_user_ids_return_404_on_destroy(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $otherSuperAdmin = User::factory()->superAdmin()->create();
        $regularUser = User::factory()->create();

        foreach ([$regularUser, $otherSuperAdmin, $superAdmin] as $nonAdmin) {
            $this->actingAs($superAdmin)
                ->delete(route('super-admin.admins.destroy', $nonAdmin))
                ->assertNotFound();

            $this->assertDatabaseHas('users', ['id' => $nonAdmin->id]);
        }
    }

    public function test_admin_and_user_are_forbidden_and_guest_is_redirected_on_destroy(): void
    {
        $avatarPath = self::fakeAvatar('aman.png')->store('avatars', 'public');
        $targetAdmin = User::factory()->admin()->create();
        $targetAdmin->profile()->create(['avatar_path' => $avatarPath]);

        $this->delete(route('super-admin.admins.destroy', $targetAdmin))->assertRedirect('/login');

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $unauthorizedUser) {
            $this->actingAs($unauthorizedUser)
                ->delete(route('super-admin.admins.destroy', $targetAdmin))
                ->assertForbidden();
        }

        $this->assertDatabaseHas('users', ['id' => $targetAdmin->id]);
        Storage::disk('public')->assertExists($avatarPath);
    }
}
