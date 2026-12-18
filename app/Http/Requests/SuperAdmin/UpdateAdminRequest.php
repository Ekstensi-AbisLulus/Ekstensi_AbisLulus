<?php

namespace App\Http\Requests\SuperAdmin;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user?->isSuperAdmin()) {
            return false;
        }

        $admin = $this->route('admin');

        if (! $admin instanceof User) {
            return false;
        }

        abort_unless($admin->isAdmin(), 404);

        return $user->can('update', $admin);
    }

    /**
     * Tidak ada field role: role akun admin tidak dapat diubah dari form ini (PBI-28).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $admin = $this->route('admin');
        $ignoreId = $admin instanceof User ? $admin->id : null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($ignoreId)],
            'status' => ['required', Rule::enum(UserStatus::class)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.max' => 'Nama lengkap maksimal 100 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 150 karakter.',
            'email.unique' => 'Email sudah terdaftar. Gunakan email lain.',
            'status.required' => 'Status akun wajib dipilih.',
            'status.'.Enum::class => 'Status akun tidak valid.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }
}
