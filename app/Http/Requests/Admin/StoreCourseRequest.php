<?php

namespace App\Http\Requests\Admin;

use App\Models\Course;
use Illuminate\Foundation\Http\FormRequest;

class StoreCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Course::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'thumbnail_url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'is_published' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul kursus wajib diisi.',
            'title.max' => 'Judul kursus maksimal 200 karakter.',
            'description.required' => 'Deskripsi kursus wajib diisi.',
            'thumbnail.image' => 'File thumbnail harus berupa gambar.',
            'thumbnail.mimes' => 'Format gambar thumbnail harus JPG, JPEG, PNG, atau WebP.',
            'thumbnail.max' => 'Ukuran gambar thumbnail maksimal 2 MB.',
            'thumbnail_url.url' => 'URL thumbnail harus berupa URL yang valid (http/https).',
            'thumbnail_url.max' => 'URL thumbnail maksimal 2048 karakter.',
            'is_published.boolean' => 'Status publikasi tidak valid.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $thumbnailUrl = trim((string) $this->input('thumbnail_url'));

        $this->merge([
            'title' => trim((string) $this->input('title')),
            'description' => trim((string) $this->input('description')),
            'thumbnail_url' => $thumbnailUrl === '' ? null : $thumbnailUrl,
        ]);
    }
}
