<?php

namespace App\Http\Requests\Admin;

use App\Enums\OrganizationType;
use App\Http\Requests\Concerns\ProfileRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PBI-07/08 — simpan profil admin (nama, No. HP, bio, foto).
 * Admin juga mengisi data Organisasi/Komunitas; Super Admin tetap memakai field institusi.
 */
class UpdateProfileRequest extends FormRequest
{
    use ProfileRules;

    /**
     * Field URL organisasi => label untuk pesan validasi.
     */
    private const URL_FIELDS = [
        'instagram_url' => 'Link Instagram',
        'linkedin_url' => 'Link LinkedIn',
        'website_url' => 'Link website',
        'join_url' => 'Link gabung',
    ];

    /**
     * Otorisasi dilakukan lewat UserProfilePolicy di controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizePhone();

        // Input kosong dari form dianggap null agar aturan "nullable|url" berlaku.
        foreach (array_keys(self::URL_FIELDS) as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field)) ?: null]);
            }
        }
    }

    /**
     * Field Organisasi/Komunitas hanya untuk role admin.
     */
    public function isOrganizationProfile(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'phone' => $this->phoneRules(),
            'bio' => ['nullable', 'string', 'max:1000'],
            'avatar' => $this->avatarRules(),
        ];

        if (! $this->isOrganizationProfile()) {
            return $rules + ['institution' => ['nullable', 'string', 'max:150']];
        }

        $url = ['nullable', 'string', 'max:2048', 'url:http,https'];

        return $rules + [
            'organization_type' => ['required', Rule::enum(OrganizationType::class)],
            'organization_name' => ['required', 'string', 'max:150'],
            'organization_description' => ['nullable', 'string', 'max:1000'],
            'instagram_url' => $url,
            'linkedin_url' => $url,
            'website_url' => $url,
            'join_url' => ['required_if:organization_type,'.OrganizationType::Community->value, ...$url],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama lengkap',
            'phone' => 'No. HP/WhatsApp',
            'institution' => 'institusi/komunitas',
            'bio' => 'bio',
            'avatar' => 'foto profil',
            'organization_type' => 'jenis',
            'organization_name' => 'nama organisasi/komunitas',
            'organization_description' => 'deskripsi',
        ] + array_map('strtolower', self::URL_FIELDS);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $messages = $this->profileMessages() + [
            'name.required' => 'Nama lengkap wajib diisi.',
            'name.max' => 'Nama lengkap maksimal 100 karakter.',
            'institution.max' => 'Institusi/komunitas maksimal 150 karakter.',
            'bio.max' => 'Bio maksimal 1000 karakter.',
            'organization_type.required' => 'Jenis wajib dipilih (Organisasi atau Komunitas).',
            'organization_type.enum' => 'Jenis harus Organisasi atau Komunitas.',
            'organization_name.required' => 'Nama organisasi/komunitas wajib diisi.',
            'organization_name.max' => 'Nama organisasi/komunitas maksimal 150 karakter.',
            'organization_description.max' => 'Deskripsi maksimal 1000 karakter.',
            'join_url.required_if' => 'Link gabung wajib diisi untuk komunitas.',
        ];

        foreach (self::URL_FIELDS as $field => $label) {
            $messages[$field.'.url'] = $label.' harus berupa URL yang valid (diawali http:// atau https://).';
            $messages[$field.'.max'] = $label.' maksimal 2048 karakter.';
        }

        return $messages;
    }
}
