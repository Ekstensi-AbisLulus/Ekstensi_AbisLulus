<?php

namespace App\Http\Requests;

use App\Models\Testimonial;
use Illuminate\Foundation\Http\FormRequest;

class StoreTestimonialRequest extends FormRequest
{
    public const MIN_LENGTH = 20;

    public const MAX_LENGTH = 500;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Testimonial::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => ['required', 'string', 'min:'.self::MIN_LENGTH, 'max:'.self::MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content.required' => 'Isi testimoni wajib diisi.',
            'content.string' => 'Isi testimoni harus berupa teks.',
            'content.min' => 'Isi testimoni minimal '.self::MIN_LENGTH.' karakter.',
            'content.max' => 'Isi testimoni maksimal '.self::MAX_LENGTH.' karakter.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'content' => trim((string) $this->input('content')),
        ]);
    }
}
