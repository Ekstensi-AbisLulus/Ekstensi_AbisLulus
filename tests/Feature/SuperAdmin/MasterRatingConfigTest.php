<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\LearningMaterial;
use App\Models\LearningReview;
use App\Models\RatingOption;
use App\Models\RatingQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterRatingConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_super_admin_sees_default_likert_question_options_and_min_quiz_score(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();

        $response = $this->actingAs($superAdmin)->get(route('super-admin.rating-config.edit'));

        $response->assertOk()
            ->assertSee('Master Rating')
            ->assertSee(RatingQuestion::DEFAULT_QUESTION)
            ->assertSee('Skor Minimum Kuis')
            ->assertSee('Sangat Tidak Merekomendasikan')
            ->assertSee('Tidak Merekomendasikan')
            ->assertSee('Netral')
            ->assertSee('Merekomendasikan')
            ->assertSee('Sangat Merekomendasikan');

        $question = RatingQuestion::activeConfig();
        $this->assertSame(RatingQuestion::DEFAULT_MIN_QUIZ_SCORE, $question->min_quiz_score);
        $this->assertCount(5, $question->options);
        $this->assertSame([1, 2, 3, 4, 5], $question->options->pluck('score')->all());
        $this->assertTrue($question->options->firstWhere('score', 5)->is_top_recommendation);
        $this->assertFalse($question->options->firstWhere('score', 1)->is_top_recommendation);
    }

    public function test_super_admin_can_update_question_min_quiz_score_and_add_extra_options(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $question = RatingQuestion::activeConfig();
        $existingOptions = $question->options->values();

        $payloadOptions = $existingOptions->map(fn (RatingOption $option) => [
            'id' => $option->id,
            'score' => $option->score,
            'label' => $option->score === 3 ? 'Cukup Merekomendasikan' : $option->label,
        ])->all();

        $payloadOptions[] = [
            'id' => null,
            'score' => 6,
            'label' => 'Wajib Ditonton Semua Lulusan',
        ];

        $this->actingAs($superAdmin)
            ->put(route('super-admin.rating-config.update'), [
                'question_text' => 'Seberapa besar anda merekomendasikan video ini kepada teman lain?',
                'min_quiz_score' => 80,
                'options' => $payloadOptions,
                'top_recommendation_index' => 5,
            ])
            ->assertRedirect(route('super-admin.rating-config.edit'))
            ->assertSessionHas('success');

        $fresh = RatingQuestion::activeConfig();
        $this->assertSame('Seberapa besar anda merekomendasikan video ini kepada teman lain?', $fresh->question_text);
        $this->assertSame(80, $fresh->min_quiz_score);
        $this->assertSame($superAdmin->id, $fresh->updated_by);
        $this->assertCount(6, $fresh->options);
        $this->assertSame('Cukup Merekomendasikan', $fresh->options->firstWhere('score', 3)->label);
        $this->assertSame('Wajib Ditonton Semua Lulusan', $fresh->options->firstWhere('score', 6)->label);
        $this->assertTrue($fresh->options->firstWhere('score', 6)->is_top_recommendation);
        $this->assertFalse($fresh->options->firstWhere('score', 5)->is_top_recommendation);
    }

    public function test_removing_option_soft_deletes_it_and_preserves_existing_reviews(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();
        $material = LearningMaterial::factory()->create(['is_published' => true]);
        $question = RatingQuestion::activeConfig();
        $optionToRemove = $question->options->firstWhere('score', 3);

        $review = LearningReview::create([
            'user_id' => $user->id,
            'material_id' => $material->id,
            'rating' => $optionToRemove->score,
            'rating_option_id' => $optionToRemove->id,
        ]);

        $remainingOptions = $question->options
            ->reject(fn (RatingOption $option) => $option->id === $optionToRemove->id)
            ->values()
            ->map(fn (RatingOption $option) => [
                'id' => $option->id,
                'score' => $option->score,
                'label' => $option->label,
            ])
            ->all();

        $this->actingAs($superAdmin)
            ->put(route('super-admin.rating-config.update'), [
                'question_text' => $question->question_text,
                'min_quiz_score' => 70,
                'options' => $remainingOptions,
                'top_recommendation_index' => count($remainingOptions) - 1,
            ])
            ->assertRedirect(route('super-admin.rating-config.edit'));

        $this->assertSoftDeleted('rating_options', ['id' => $optionToRemove->id]);

        $freshReview = $review->fresh()->load('ratingOption');
        $this->assertSame($optionToRemove->id, $freshReview->rating_option_id);
        $this->assertNotNull($freshReview->ratingOption);
        $this->assertSame('Netral', $freshReview->ratingOption->label);
    }

    public function test_validation_rejects_invalid_master_rating_payloads(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        RatingQuestion::activeConfig();

        // Pertanyaan kosong, skor minimum di luar rentang, & opsi kurang dari 2
        $this->actingAs($superAdmin)
            ->put(route('super-admin.rating-config.update'), [
                'question_text' => '',
                'min_quiz_score' => 120,
                'options' => [
                    ['id' => null, 'score' => 1, 'label' => 'Satu Saja'],
                ],
                'top_recommendation_index' => 0,
            ])
            ->assertSessionHasErrors(['question_text', 'min_quiz_score', 'options']);

        // Skor duplikat & label duplikat
        $this->actingAs($superAdmin)
            ->put(route('super-admin.rating-config.update'), [
                'question_text' => 'Pertanyaan valid',
                'min_quiz_score' => -5,
                'options' => [
                    ['id' => null, 'score' => 5, 'label' => 'Sangat Baik'],
                    ['id' => null, 'score' => 5, 'label' => 'sangat baik'],
                ],
                'top_recommendation_index' => 5,
            ])
            ->assertSessionHasErrors(['min_quiz_score', 'options.0.score', 'options.1.score', 'options', 'top_recommendation_index']);
    }

    public function test_only_super_admin_can_access_and_update_master_rating(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->get(route('super-admin.rating-config.edit'))
            ->assertRedirect(route('login'));

        $this->actingAs($admin)
            ->get(route('super-admin.rating-config.edit'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('super-admin.rating-config.update'), [
                'question_text' => 'Diubah admin',
                'min_quiz_score' => 70,
                'options' => [
                    ['id' => null, 'score' => 1, 'label' => 'Kurang'],
                    ['id' => null, 'score' => 2, 'label' => 'Baik'],
                ],
                'top_recommendation_index' => 1,
            ])
            ->assertForbidden();

        $this->actingAs($user)
            ->get(route('super-admin.rating-config.edit'))
            ->assertForbidden();

        $this->actingAs($user)
            ->put(route('super-admin.rating-config.update'), [
                'question_text' => 'Diubah user',
                'min_quiz_score' => 70,
                'options' => [
                    ['id' => null, 'score' => 1, 'label' => 'Kurang'],
                    ['id' => null, 'score' => 2, 'label' => 'Baik'],
                ],
                'top_recommendation_index' => 1,
            ])
            ->assertForbidden();
    }
}
