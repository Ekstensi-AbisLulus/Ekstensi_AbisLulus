<?php

namespace App\Http\Requests\SuperAdmin;

use App\Models\RatingQuestion;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateRatingQuestionRequest extends FormRequest
{
    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 10;

    public const MIN_SCORE = 1;

    public const MAX_SCORE = 10;

    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question_text' => ['required', 'string', 'max:500'],
            'min_quiz_score' => ['required', 'integer', 'min:0', 'max:100'],
            'options' => ['required', 'array', 'list', 'min:'.self::MIN_OPTIONS, 'max:'.self::MAX_OPTIONS],
            'options.*' => ['array'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.score' => ['required', 'integer', 'min:'.self::MIN_SCORE, 'max:'.self::MAX_SCORE, 'distinct'],
            'options.*.label' => ['required', 'string', 'max:150'],
            'top_recommendation_index' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'question_text.required' => 'Pertanyaan rating wajib diisi.',
            'question_text.max' => 'Pertanyaan rating maksimal 500 karakter.',
            'min_quiz_score.required' => 'Skor minimum kuis wajib diisi.',
            'min_quiz_score.integer' => 'Skor minimum kuis harus berupa angka bulat.',
            'min_quiz_score.min' => 'Skor minimum kuis minimal 0.',
            'min_quiz_score.max' => 'Skor minimum kuis maksimal 100.',
            'options.required' => 'Minimal harus ada '.self::MIN_OPTIONS.' opsi jawaban.',
            'options.array' => 'Format opsi jawaban tidak valid.',
            'options.list' => 'Format opsi jawaban tidak valid.',
            'options.min' => 'Minimal harus ada '.self::MIN_OPTIONS.' opsi jawaban.',
            'options.max' => 'Maksimal '.self::MAX_OPTIONS.' opsi jawaban.',
            'options.*.array' => 'Opsi ke-:position tidak valid.',
            'options.*.id.integer' => 'ID opsi ke-:position tidak valid.',
            'options.*.score.required' => 'Opsi ke-:position: nilai skala wajib diisi.',
            'options.*.score.integer' => 'Opsi ke-:position: nilai skala harus berupa angka bulat.',
            'options.*.score.min' => 'Opsi ke-:position: nilai skala minimal '.self::MIN_SCORE.'.',
            'options.*.score.max' => 'Opsi ke-:position: nilai skala maksimal '.self::MAX_SCORE.'.',
            'options.*.score.distinct' => 'Opsi ke-:position: nilai skala tidak boleh duplikat.',
            'options.*.label.required' => 'Opsi ke-:position: label jawaban wajib diisi.',
            'options.*.label.string' => 'Opsi ke-:position: label jawaban tidak valid.',
            'options.*.label.max' => 'Opsi ke-:position: label jawaban maksimal 150 karakter.',
            'top_recommendation_index.required' => 'Pilih satu opsi sebagai penanda rekomendasi tertinggi.',
            'top_recommendation_index.integer' => 'Pilihan rekomendasi tertinggi tidak valid.',
            'top_recommendation_index.min' => 'Pilihan rekomendasi tertinggi tidak valid.',
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $options = $this->input('options');

                if (! is_array($options)) {
                    return;
                }

                $indexed = array_values($options);
                $topIndex = $this->input('top_recommendation_index');

                if (is_numeric($topIndex)
                    && ! $validator->errors()->has('top_recommendation_index')
                    && ! array_key_exists((int) $topIndex, $indexed)) {
                    $validator->errors()->add('top_recommendation_index', 'Opsi rekomendasi tertinggi yang dipilih tidak valid.');
                }

                $labels = collect($indexed)
                    ->map(fn ($option) => is_array($option) && is_string($option['label'] ?? null) ? mb_strtolower($option['label']) : null)
                    ->filter(fn ($label) => $label !== null && $label !== '');

                if ($labels->count() !== $labels->unique()->count()) {
                    $validator->errors()->add('options', 'Label antar opsi jawaban tidak boleh sama.');
                }

                $activeQuestion = RatingQuestion::activeConfig();
                $validOptionIds = $activeQuestion->options->pluck('id')->all();

                foreach ($indexed as $index => $option) {
                    $optionId = is_array($option) ? ($option['id'] ?? null) : null;

                    if ($optionId !== null && ! in_array((int) $optionId, $validOptionIds, true)) {
                        $validator->errors()->add("options.{$index}.id", 'Opsi ke-'.($index + 1).' tidak ditemukan pada konfigurasi aktif.');
                    }
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $options = $this->input('options');

        if (is_array($options)) {
            $options = array_map(function ($option) {
                if (! is_array($option)) {
                    return $option;
                }

                $id = $option['id'] ?? null;
                $option['id'] = ($id === '' || $id === null) ? null : $id;

                if (is_string($option['label'] ?? null)) {
                    $option['label'] = trim($option['label']);
                }

                return $option;
            }, $options);
        }

        $this->merge([
            'question_text' => trim((string) $this->input('question_text')),
            'options' => $options,
        ]);
    }
}
