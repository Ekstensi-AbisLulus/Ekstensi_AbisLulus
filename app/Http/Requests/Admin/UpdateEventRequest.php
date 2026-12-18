<?php

namespace App\Http\Requests\Admin;

use App\Enums\EventStatus;
use App\Models\CareerEvent;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Throwable;

class UpdateEventRequest extends StoreEventRequest
{
    private ?int $activeRegistrationCount = null;

    public function authorize(): bool
    {
        $event = $this->event();

        return $event instanceof CareerEvent
            && ($this->user()?->can('update', $event) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        // "Di masa depan" hanya dicek bila nilainya diubah, agar kegiatan yang sudah
        // berjalan tetap bisa diperbaiki (mis. deskripsinya).
        $rules['start_at'] = $this->dateTimeChanged('start_at')
            ? ['required', 'date', 'after:now']
            : ['required', 'date'];

        $rules['registration_closes_at'] = $this->dateTimeChanged('registration_closes_at')
            ? ['nullable', 'date', 'after:now', 'before_or_equal:start_at']
            : ['nullable', 'date', 'before_or_equal:start_at'];

        $rules['capacity'] = [
            'bail',
            'nullable',
            'integer',
            'min:1',
            function (string $attribute, mixed $value, Closure $fail): void {
                $active = $this->activeRegistrationCount();

                if ((int) $value < $active) {
                    $fail(static::capacityMessage($active));
                }
            },
        ];

        $rules['status'] = [
            'bail',
            'required',
            Rule::enum(EventStatus::class),
            function (string $attribute, mixed $value, Closure $fail): void {
                $status = EventStatus::from($value);

                if ($status === EventStatus::Completed && ! $this->endAtHasPassed()) {
                    $fail('Status Selesai hanya bisa dipilih setelah waktu selesai kegiatan lewat.');
                }

                $active = $this->activeRegistrationCount();

                if ($status === EventStatus::Draft && $this->event()->status !== EventStatus::Draft && $active > 0) {
                    $fail(static::draftMessage($active));
                }
            },
        ];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'status.enum' => 'Status kegiatan tidak valid.',
        ]);
    }

    public static function capacityMessage(int $active): string
    {
        return "Kuota minimal {$active} karena sudah ada {$active} pendaftar.";
    }

    public static function draftMessage(int $active): string
    {
        return "Kegiatan tidak bisa dikembalikan ke Draf karena sudah ada {$active} pendaftar.";
    }

    public function event(): ?CareerEvent
    {
        $event = $this->route('event');

        return $event instanceof CareerEvent ? $event : null;
    }

    private function activeRegistrationCount(): int
    {
        return $this->activeRegistrationCount ??= $this->event()->activeRegistrations()->count();
    }

    /**
     * Bandingkan per menit dengan nilai tersimpan (input datetime-local tidak punya detik).
     */
    private function dateTimeChanged(string $field): bool
    {
        $stored = $this->event()?->{$field}?->format('Y-m-d H:i');
        $input = $this->input($field);

        if (blank($input)) {
            return $stored !== null;
        }

        try {
            return Carbon::parse((string) $input)->format('Y-m-d H:i') !== $stored;
        } catch (Throwable) {
            return true;
        }
    }

    private function endAtHasPassed(): bool
    {
        try {
            return Carbon::parse((string) $this->input('end_at'))->isPast();
        } catch (Throwable) {
            return false;
        }
    }
}
