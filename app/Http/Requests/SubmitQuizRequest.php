<?php

namespace App\Http\Requests;

use App\Models\Quiz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Jawaban kuis: answers[question_id] = option_id. Soal yang tidak dijawab boleh kosong (dihitung salah).
 */
class SubmitQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isUser() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'answers' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answers.array' => 'Jawaban tidak valid. Muat ulang halaman kuis lalu coba lagi.',
        ];
    }

    /**
     * Setiap soal harus milik kuis ini dan setiap opsi harus milik soalnya (mencegah manipulasi form).
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $answers = $this->input('answers');

                if (! is_array($answers) || $answers === [] || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $options = $this->quiz()->questions()->with('options:id,question_id')->get()
                    ->mapWithKeys(fn ($question) => [$question->id => $question->options->pluck('id')->all()]);

                foreach ($answers as $questionId => $optionId) {
                    if (! isset($options[$questionId]) || ! ctype_digit((string) $optionId) || ! in_array((int) $optionId, $options[$questionId], true)) {
                        $validator->errors()->add('answers', 'Jawaban tidak valid. Muat ulang halaman kuis lalu coba lagi.');

                        return;
                    }
                }
            },
        ];
    }

    /**
     * @return array<int, int> question_id => option_id
     */
    public function answers(): array
    {
        return collect($this->validated('answers') ?? [])
            ->mapWithKeys(fn ($optionId, $questionId) => [(int) $questionId => (int) $optionId])
            ->all();
    }

    private function quiz(): Quiz
    {
        return $this->route('quiz');
    }
}
