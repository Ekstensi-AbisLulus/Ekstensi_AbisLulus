<?php

namespace App\Http\Requests\Admin;

use App\Models\Quiz;
use Illuminate\Validation\Validator;

/**
 * PBI-16: aturan sama dengan PBI-14, ditambah id soal lama (questions[i][id]) yang harus milik kuis ini.
 */
class UpdateQuizRequest extends StoreQuizRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->quiz()) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        // Materi yang tidak berubah (termasuk kosong pada kuis lama) tidak diperiksa ulang.
        $rules['material_id'] = $this->materialUnchanged()
            ? ['nullable']
            : $this->materialRules($this->quiz());

        $rules['questions.*.id'] = ['nullable', 'integer'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return parent::messages() + [
            'questions.*.id.integer' => 'Data soal tidak valid. Muat ulang halaman lalu coba lagi.',
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator): void {
                $questions = $this->input('questions');

                if (! is_array($questions)) {
                    return;
                }

                $ids = collect($questions)
                    ->map(fn ($question) => is_array($question) ? ($question['id'] ?? null) : null)
                    ->filter(fn ($id) => $id !== null && $id !== '')
                    ->map(fn ($id) => (int) $id);

                if ($ids->isEmpty()) {
                    return;
                }

                // Hanya soal aktif milik kuis ini, dan tiap soal hanya boleh muncul sekali.
                $owned = $this->quiz()->questions()->whereKey($ids->all())->pluck('id');

                if ($ids->count() !== $ids->unique()->count() || $owned->count() !== $ids->unique()->count()) {
                    $validator->errors()->add('questions', 'Data soal tidak valid. Muat ulang halaman lalu coba lagi.');
                }
            },
        ];
    }

    public function materialUnchanged(): bool
    {
        $input = $this->input('material_id');
        $current = $this->quiz()->material_id;

        if ($input === null || $input === '') {
            return $current === null;
        }

        return $current !== null && (string) $input === (string) $current;
    }

    private function quiz(): Quiz
    {
        return $this->route('quiz');
    }
}
