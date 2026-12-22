<?php

namespace App\Http\Requests\Admin\Concerns;

use App\Models\Course;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Field kursus, urutan, dan durasi pada form tambah/ubah materi.
 */
trait ValidatesMaterialCourseFields
{
    private const INVALID_COURSE_MESSAGE = 'Kursus tidak valid.';

    /**
     * @return array<string, mixed>
     */
    protected function courseFieldRules(): array
    {
        return [
            'course_id' => [
                'required',
                'integer',
                Rule::exists('courses', 'id')->whereNull('deleted_at'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $course = Course::find($value);

                    // Admin hanya boleh memasukkan materi ke kursus miliknya; super admin ke semua kursus.
                    if ($course && ! $this->user()?->can('update', $course)) {
                        $fail(self::INVALID_COURSE_MESSAGE);
                    }
                },
            ],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'duration' => [
                'required',
                'string',
                'regex:/^\d{1,3}:[0-5]\d$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (static::parseDuration((string) $value) === 0) {
                        $fail('Durasi video minimal 0:01.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function courseFieldMessages(): array
    {
        return [
            'course_id.required' => 'Kursus wajib dipilih.',
            'course_id.integer' => self::INVALID_COURSE_MESSAGE,
            'course_id.exists' => self::INVALID_COURSE_MESSAGE,
            'sort_order.integer' => 'Urutan harus berupa angka.',
            'sort_order.min' => 'Urutan minimal 1.',
            'sort_order.max' => 'Urutan maksimal 9999.',
            'duration.required' => 'Durasi video wajib diisi.',
            'duration.regex' => 'Durasi video harus berformat menit:detik, misalnya 12:30.',
        ];
    }

    protected function prepareCourseFields(): void
    {
        $sortOrder = trim((string) $this->input('sort_order'));

        $this->merge([
            'duration' => trim((string) $this->input('duration')),
            'sort_order' => $sortOrder === '' ? null : $sortOrder,
        ]);
    }

    /**
     * Durasi tervalidasi dalam detik.
     */
    public function durationSeconds(): int
    {
        return static::parseDuration((string) $this->validated('duration'));
    }

    protected static function parseDuration(string $value): int
    {
        if (! preg_match('/^(\d{1,3}):([0-5]\d)$/', $value, $matches)) {
            return 0;
        }

        return (int) $matches[1] * 60 + (int) $matches[2];
    }
}
