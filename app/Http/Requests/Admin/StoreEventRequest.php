<?php

namespace App\Http\Requests\Admin;

use App\Enums\EventCategory;
use App\Enums\EventPlatform;
use App\Enums\EventStatus;
use App\Models\CareerEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', CareerEvent::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
            'category' => ['required', Rule::enum(EventCategory::class)],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'thumbnail_url' => ['nullable', 'string', 'url:http,https', 'max:2048'],
            'start_at' => ['required', 'date', 'after:now'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'registration_closes_at' => ['nullable', 'date', 'after:now', 'before_or_equal:start_at'],
            'platform' => ['required', Rule::enum(EventPlatform::class)],
            'meeting_url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'status' => ['required', Rule::in([EventStatus::Draft->value, EventStatus::Published->value])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul kegiatan wajib diisi.',
            'title.max' => 'Judul kegiatan maksimal 200 karakter.',
            'description.required' => 'Deskripsi kegiatan wajib diisi.',
            'category.required' => 'Kategori wajib dipilih.',
            'category.enum' => 'Kategori tidak valid.',
            'thumbnail.image' => 'File sampul harus berupa gambar.',
            'thumbnail.mimes' => 'Format gambar sampul harus JPG, JPEG, PNG, atau WebP.',
            'thumbnail.max' => 'Ukuran gambar sampul maksimal 2 MB.',
            'thumbnail_url.url' => 'URL sampul harus berupa URL yang valid (http/https).',
            'thumbnail_url.max' => 'URL sampul maksimal 2048 karakter.',
            'start_at.required' => 'Waktu mulai wajib diisi.',
            'start_at.date' => 'Waktu mulai tidak valid.',
            'start_at.after' => 'Waktu mulai harus di masa depan.',
            'end_at.required' => 'Waktu selesai wajib diisi.',
            'end_at.date' => 'Waktu selesai tidak valid.',
            'end_at.after' => 'Waktu selesai harus setelah waktu mulai.',
            'registration_closes_at.date' => 'Batas pendaftaran tidak valid.',
            'registration_closes_at.after' => 'Batas pendaftaran harus di masa depan.',
            'registration_closes_at.before_or_equal' => 'Batas pendaftaran tidak boleh melewati waktu mulai.',
            'platform.required' => 'Platform wajib dipilih.',
            'platform.enum' => 'Platform tidak valid.',
            'meeting_url.required' => 'Link meeting wajib diisi.',
            'meeting_url.url' => 'Link meeting harus berupa URL yang valid (http/https).',
            'meeting_url.max' => 'Link meeting maksimal 2048 karakter.',
            'capacity.integer' => 'Kuota harus berupa bilangan bulat.',
            'capacity.min' => 'Kuota minimal 1. Kosongkan bila tanpa batas.',
            'status.required' => 'Status wajib dipilih.',
            'status.in' => 'Status kegiatan baru hanya boleh Draf atau Dipublikasikan.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => trim((string) $this->input('title')),
            'description' => trim((string) $this->input('description')),
            'meeting_url' => trim((string) $this->input('meeting_url')),
            'thumbnail_url' => $this->blankToNull('thumbnail_url'),
            'registration_closes_at' => $this->blankToNull('registration_closes_at'),
            'capacity' => $this->blankToNull('capacity'),
        ]);
    }

    private function blankToNull(string $key): ?string
    {
        $value = trim((string) $this->input($key));

        return $value === '' ? null : $value;
    }
}
