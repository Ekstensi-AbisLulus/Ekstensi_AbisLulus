<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\Testimonial;
use App\Models\TestimonialQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestimonialManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_super_admin_sees_default_question_and_can_update_it(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $this->actingAs($superAdmin)
            ->get(route('super-admin.testimonials.index'))
            ->assertOk()
            ->assertSee('Master Pertanyaan &amp; Kurasi Testimoni', false)
            ->assertSee(TestimonialQuestion::DEFAULT_QUESTION)
            ->assertSee('Tampil di Landing: 0 / 10');

        $newQuestion = 'Ceritakan dampak AbisLulus terhadap kesiapan kerja dan pengembangan dirimu!';

        $this->actingAs($superAdmin)
            ->put(route('super-admin.testimonials.question.update'), [
                'question_text' => $newQuestion,
            ])
            ->assertRedirect(route('super-admin.testimonials.index'))
            ->assertSessionHas('success');

        $fresh = TestimonialQuestion::activeConfig();
        $this->assertSame($newQuestion, $fresh->question_text);
        $this->assertSame($superAdmin->id, $fresh->updated_by);

        // Validasi pertanyaan kosong atau terlalu panjang
        $this->actingAs($superAdmin)
            ->put(route('super-admin.testimonials.question.update'), [
                'question_text' => '',
            ])
            ->assertSessionHasErrors('question_text');
    }

    public function test_super_admin_can_curate_up_to_ten_visible_testimonials(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $question = TestimonialQuestion::activeConfig();

        $testimonials = collect(range(1, 11))->map(fn (int $i) => Testimonial::create([
            'user_id' => User::factory()->create(['name' => 'Peserta '.$i])->id,
            'testimonial_question_id' => $question->id,
            'content' => 'Pengalaman belajar bersama AbisLulus sangat membantu persiapan karier saya ke-'.$i.'.',
            'rating' => null,
            'is_visible' => $i <= 10,
        ]));

        $eleventh = $testimonials->last();
        $first = $testimonials->first();

        // Kuota 10/10 penuh -> mencoba menampilkan yang ke-11 ditolak
        $this->actingAs($superAdmin)
            ->from(route('super-admin.testimonials.index'))
            ->patch(route('super-admin.testimonials.toggle', $eleventh))
            ->assertRedirect(route('super-admin.testimonials.index'))
            ->assertSessionHas('error');

        $this->assertFalse($eleventh->fresh()->is_visible);
        $this->assertSame(10, Testimonial::visible()->count());

        // Sembunyikan 1 testimoni -> kini yang ke-11 boleh ditampilkan
        $this->actingAs($superAdmin)
            ->from(route('super-admin.testimonials.index'))
            ->patch(route('super-admin.testimonials.toggle', $first))
            ->assertRedirect(route('super-admin.testimonials.index'))
            ->assertSessionHas('success');

        $this->assertFalse($first->fresh()->is_visible);

        $this->actingAs($superAdmin)
            ->from(route('super-admin.testimonials.index'))
            ->patch(route('super-admin.testimonials.toggle', $eleventh))
            ->assertRedirect(route('super-admin.testimonials.index'))
            ->assertSessionHas('success');

        $this->assertTrue($eleventh->fresh()->is_visible);
        $this->assertSame(10, Testimonial::visible()->count());
    }

    public function test_super_admin_can_search_and_filter_testimonials(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $question = TestimonialQuestion::activeConfig();

        $siti = User::factory()->create(['name' => 'Siti Nurhaliza']);
        $budi = User::factory()->create(['name' => 'Budi Santoso']);

        Testimonial::create([
            'user_id' => $siti->id,
            'testimonial_question_id' => $question->id,
            'content' => 'Sangat membantu persiapan wawancara pertama saya di perusahaan teknologi.',
            'is_visible' => true,
        ]);

        Testimonial::create([
            'user_id' => $budi->id,
            'testimonial_question_id' => $question->id,
            'content' => 'Materi Excel dan CV sangat mudah dipraktikkan oleh lulusan baru.',
            'is_visible' => false,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('super-admin.testimonials.index', ['visibility' => 'visible']))
            ->assertOk()
            ->assertSee('Siti Nurhaliza')
            ->assertDontSee('Budi Santoso');

        $this->actingAs($superAdmin)
            ->get(route('super-admin.testimonials.index', ['search' => 'Excel']))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertDontSee('Siti Nurhaliza');
    }

    public function test_only_super_admin_can_manage_testimonials_and_question(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $testimonial = Testimonial::create([
            'user_id' => $user->id,
            'content' => 'Pengalaman belajar gratis di AbisLulus benar-benar bermanfaat sekali.',
            'is_visible' => false,
        ]);

        $this->get(route('super-admin.testimonials.index'))->assertRedirect(route('login'));
        $this->put(route('super-admin.testimonials.question.update'), ['question_text' => 'X'])->assertRedirect(route('login'));
        $this->patch(route('super-admin.testimonials.toggle', $testimonial))->assertRedirect(route('login'));

        foreach ([$admin, $user] as $actor) {
            $this->actingAs($actor)->get(route('super-admin.testimonials.index'))->assertForbidden();
            $this->actingAs($actor)->put(route('super-admin.testimonials.question.update'), ['question_text' => 'Diubah ilegal'])->assertForbidden();
            $this->actingAs($actor)->patch(route('super-admin.testimonials.toggle', $testimonial))->assertForbidden();
        }
    }
}
