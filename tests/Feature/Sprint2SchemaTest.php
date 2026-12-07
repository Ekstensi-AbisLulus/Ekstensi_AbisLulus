<?php

namespace Tests\Feature;

use App\Enums\OrganizationType;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\Course;
use App\Models\EventRegistration;
use App\Models\LearningMaterial;
use App\Models\MaterialProgress;
use App\Models\User;
use App\Models\UserProfile;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Fondasi skema Sprint 2: kursus, progres video, soft delete, presensi event, profil organisasi.
 */
class Sprint2SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_slug_is_generated_and_unique_including_trashed(): void
    {
        $first = Course::factory()->create(['title' => 'Siap Kerja']);
        $first->delete();
        $second = Course::factory()->create(['title' => 'Siap Kerja']);

        $this->assertSame('siap-kerja', $first->slug);
        $this->assertSame('siap-kerja-2', $second->slug);
    }

    public function test_course_materials_are_ordered_and_material_without_course_still_works(): void
    {
        $course = Course::factory()->create();
        $second = LearningMaterial::factory()->forCourse($course, 2)->create();
        $first = LearningMaterial::factory()->forCourse($course, 1)->create();
        $standalone = LearningMaterial::factory()->create();

        $this->assertSame([$first->id, $second->id], $course->materials->pluck('id')->all());
        $this->assertSame($course->id, $first->course->id);
        $this->assertNull($standalone->course_id);
        $this->assertTrue(LearningMaterial::published()->whereKey($standalone->id)->exists());
    }

    public function test_material_progress_is_unique_per_user_and_material(): void
    {
        $progress = MaterialProgress::factory()->create();

        $this->expectException(QueryException::class);

        MaterialProgress::factory()->create([
            'user_id' => $progress->user_id,
            'material_id' => $progress->material_id,
        ]);
    }

    public function test_material_progress_keeps_material_after_soft_delete(): void
    {
        $progress = MaterialProgress::factory()->completed()->create();
        $user = $progress->user;

        $progress->material->delete();

        $fresh = $progress->fresh();
        $this->assertTrue($fresh->material->trashed());
        $this->assertTrue($fresh->isCompleted());
        $this->assertCount(1, $user->materialProgress);
    }

    public function test_event_attendance_codes_are_hashed_and_hidden(): void
    {
        $event = CareerEvent::factory()->withAttendanceCodes('MASUK1', 'KELUAR1')->create()->fresh();

        $this->assertNotSame('MASUK1', $event->checkin_code);
        $this->assertTrue(Hash::check('MASUK1', $event->checkin_code));
        $this->assertTrue(Hash::check('KELUAR1', $event->checkout_code));
        $this->assertArrayNotHasKey('checkin_code', $event->toArray());
        $this->assertSame(15, $event->checkin_window_minutes);
        $this->assertSame(10, $event->checkout_window_minutes);
    }

    public function test_registration_can_be_absent_and_keeps_event_after_soft_delete(): void
    {
        $event = CareerEvent::factory()->create();
        $user = User::factory()->create();

        $registration = EventRegistration::create([
            'user_id' => $user->id,
            'event_id' => $event->id,
            'status' => RegistrationStatus::Absent,
            'registered_at' => now(),
            'checked_in_at' => now(),
        ]);

        $event->delete();

        $fresh = $registration->fresh();
        $this->assertSame(RegistrationStatus::Absent, $fresh->status);
        $this->assertNotNull($fresh->checked_in_at);
        $this->assertTrue($fresh->event->trashed());
        $this->assertTrue($user->registeredEvents->contains($event));
    }

    public function test_user_profile_organization_fields(): void
    {
        $profile = UserProfile::factory()->organization(OrganizationType::Organization)->create()->fresh();

        $this->assertSame(OrganizationType::Organization, $profile->organization_type);
        $this->assertSame('Organisasi', $profile->organization_type->label());
        $this->assertNotNull($profile->join_url);
    }

    public function test_seeder_creates_courses_and_links_materials(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, Course::count());
        $this->assertSame(6, LearningMaterial::whereNotNull('course_id')->count());
        $this->assertGreaterThan(0, LearningMaterial::whereNull('course_id')->count());
        $this->assertSame(0, LearningMaterial::whereNull('duration_seconds')->count());
    }
}
