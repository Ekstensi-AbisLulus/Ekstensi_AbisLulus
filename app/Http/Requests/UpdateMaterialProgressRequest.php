<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMaterialProgressRequest extends FormRequest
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
            'watched_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'ended' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'watched_seconds.required' => 'Waktu tonton wajib dikirim.',
            'watched_seconds.integer' => 'Waktu tonton tidak valid.',
            'watched_seconds.min' => 'Waktu tonton tidak boleh negatif.',
            'duration_seconds.integer' => 'Durasi video tidak valid.',
            'duration_seconds.min' => 'Durasi video minimal 1 detik.',
        ];
    }
}
