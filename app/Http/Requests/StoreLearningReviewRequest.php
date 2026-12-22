<?php

namespace App\Http\Requests;

use App\Models\LearningReview;
use App\Models\RatingQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLearningReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', LearningReview::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $activeQuestion = RatingQuestion::activeConfig();

        return [
            'rating_option_id' => [
                'required',
                'integer',
                Rule::exists('rating_options', 'id')->where(
                    fn ($query) => $query
                        ->where('rating_question_id', $activeQuestion->id)
                        ->whereNull('deleted_at')
                ),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rating_option_id.required' => 'Pilih salah satu opsi rating terlebih dahulu.',
            'rating_option_id.integer' => 'Opsi rating tidak valid.',
            'rating_option_id.exists' => 'Opsi rating tidak tersedia atau sudah diubah.',
        ];
    }
}
