<?php

namespace App\Http\Requests\Admin;

use App\Models\LearningMaterial;
use App\Models\Quiz;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PBI-14: kuis + soal dinamis + kunci jawaban.
 * Struktur input: questions[i][text], questions[i][options][j][text], questions[i][correct] = indeks opsi benar.
 */
class StoreQuizRequest extends FormRequest
{
    public const MAX_QUESTIONS = 50;

    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 6;

    public const INVALID_MATERIAL_MESSAGE = 'Materi tidak valid.';

    public function authorize(): bool
    {
        return $this->user()?->can('create', Quiz::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'material_id' => $this->materialRules(),
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1000'],
            'questions' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_QUESTIONS],
            'questions.*' => ['array'],
            'questions.*.text' => ['required', 'string', 'max:1000'],
            'questions.*.options' => ['required', 'array', 'list', 'min:'.self::MIN_OPTIONS, 'max:'.self::MAX_OPTIONS],
            'questions.*.options.*' => ['array'],
            'questions.*.options.*.text' => ['required', 'string', 'max:500'],
            'questions.*.correct' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * Materi wajib, belum terhapus, boleh dikelola pengguna, dan belum punya kuis aktif lain.
     *
     * @return array<int, mixed>
     */
    protected function materialRules(?Quiz $ignore = null): array
    {
        return [
            'required',
            'integer',
            Rule::exists('learning_materials', 'id')->whereNull('deleted_at'),
            function (string $attribute, mixed $value, Closure $fail) use ($ignore): void {
                $material = LearningMaterial::find($value);

                if (! $material) {
                    return;
                }

                // Jangan hanya mengandalkan dropdown: admin hanya boleh memakai materi miliknya.
                if (! $this->user()?->can('update', $material)) {
                    $fail(self::INVALID_MATERIAL_MESSAGE);

                    return;
                }

                // Relasi quizzes mengabaikan kuis yang sudah di-soft-delete.
                $hasActiveQuiz = $material->quizzes()
                    ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))
                    ->exists();

                if ($hasActiveQuiz) {
                    $fail('Materi ini sudah memiliki kuis aktif.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'material_id.required' => 'Materi wajib dipilih.',
            'material_id.integer' => self::INVALID_MATERIAL_MESSAGE,
            'material_id.exists' => self::INVALID_MATERIAL_MESSAGE,
            'title.required' => 'Judul kuis wajib diisi.',
            'title.max' => 'Judul kuis maksimal 200 karakter.',
            'description.max' => 'Deskripsi kuis maksimal 1000 karakter.',
            'questions.required' => 'Kuis minimal memiliki 1 soal.',
            'questions.array' => 'Format soal tidak valid.',
            'questions.list' => 'Format soal tidak valid.',
            'questions.min' => 'Kuis minimal memiliki 1 soal.',
            'questions.max' => 'Kuis maksimal '.self::MAX_QUESTIONS.' soal.',
            'questions.*.array' => 'Soal :position: format tidak valid.',
            'questions.*.text.required' => 'Soal :position: teks soal wajib diisi.',
            'questions.*.text.string' => 'Soal :position: teks soal tidak valid.',
            'questions.*.text.max' => 'Soal :position: teks soal maksimal 1000 karakter.',
            'questions.*.options.required' => 'Soal :position: minimal '.self::MIN_OPTIONS.' opsi jawaban.',
            'questions.*.options.array' => 'Soal :position: format opsi tidak valid.',
            'questions.*.options.list' => 'Soal :position: format opsi tidak valid.',
            'questions.*.options.min' => 'Soal :position: minimal '.self::MIN_OPTIONS.' opsi jawaban.',
            'questions.*.options.max' => 'Soal :position: maksimal '.self::MAX_OPTIONS.' opsi jawaban.',
            'questions.*.options.*.array' => 'Soal :position, opsi :second-position: format tidak valid.',
            'questions.*.options.*.text.required' => 'Soal :position, opsi :second-position: teks opsi wajib diisi.',
            'questions.*.options.*.text.string' => 'Soal :position, opsi :second-position: teks opsi tidak valid.',
            'questions.*.options.*.text.max' => 'Soal :position, opsi :second-position: teks opsi maksimal 500 karakter.',
            'questions.*.correct.required' => 'Soal :position: pilih satu jawaban benar.',
            'questions.*.correct.integer' => 'Soal :position: pilih satu jawaban benar.',
            'questions.*.correct.min' => 'Soal :position: pilih satu jawaban benar.',
        ];
    }

    /**
     * Pemeriksaan per soal yang tidak bisa dinyatakan dengan rule bawaan.
     *
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $questions = $this->input('questions');

                if (! is_array($questions)) {
                    return;
                }

                foreach (array_values($questions) as $i => $question) {
                    $number = $i + 1;
                    $options = is_array($question) ? ($question['options'] ?? null) : null;

                    if (! is_array($options)) {
                        continue;
                    }

                    // Kunci harus menunjuk opsi yang ada.
                    $correct = $question['correct'] ?? null;
                    if (is_numeric($correct) && ! $validator->errors()->has("questions.$i.correct")
                        && ! array_key_exists((int) $correct, array_values($options))) {
                        $validator->errors()->add("questions.$i.correct", "Soal {$number}: pilih satu jawaban benar.");
                    }

                    // Teks opsi tidak boleh sama dalam satu soal (rule distinct membandingkan lintas soal).
                    $texts = collect($options)
                        ->map(fn ($option) => is_array($option) && is_string($option['text'] ?? null) ? mb_strtolower($option['text']) : null)
                        ->filter(fn ($text) => $text !== null && $text !== '');

                    if ($texts->count() !== $texts->unique()->count()) {
                        $validator->errors()->add("questions.$i.options", "Soal {$number}: opsi jawaban tidak boleh sama.");
                    }
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $description = trim((string) $this->input('description'));
        $questions = $this->input('questions');

        if (is_array($questions)) {
            $questions = array_map(function ($question) {
                if (! is_array($question)) {
                    return $question;
                }

                if (is_string($question['text'] ?? null)) {
                    $question['text'] = trim($question['text']);
                }

                if (is_array($question['options'] ?? null)) {
                    $question['options'] = array_map(function ($option) {
                        if (is_array($option) && is_string($option['text'] ?? null)) {
                            $option['text'] = trim($option['text']);
                        }

                        return $option;
                    }, $question['options']);
                }

                return $question;
            }, $questions);
        }

        $this->merge([
            'title' => trim((string) $this->input('title')),
            'description' => $description === '' ? null : $description,
            'questions' => $questions,
        ]);
    }
}
