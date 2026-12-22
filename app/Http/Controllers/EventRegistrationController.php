<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\RegistrationState;
use App\Enums\RegistrationStatus;
use App\Models\CareerEvent;
use App\Models\EventRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pendaftaran, pembatalan, dan gabung sesi kegiatan oleh pengguna (role:user).
 * Link meeting hanya dibuka lewat redirect server, tidak pernah ditulis ke HTML.
 */
class EventRegistrationController extends Controller
{
    public function store(Request $request, CareerEvent $event): RedirectResponse
    {
        abort_if($event->status === EventStatus::Draft, 404);

        $user = $request->user();

        $rejected = DB::transaction(function () use ($event, $user): ?RegistrationState {
            // Kunci baris kegiatan: pendaftaran bersamaan antre di sini, lalu kuota dihitung ulang.
            $locked = CareerEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            $locked->loadCount('activeRegistrations');

            $state = $locked->registrationState($user);
            if ($state !== RegistrationState::CanRegister) {
                return $state;
            }

            $existing = EventRegistration::query()
                ->where('user_id', $user->id)
                ->where('event_id', $locked->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                // Pernah membatalkan: pakai baris lama (UNIQUE user_id + event_id).
                $existing->update([
                    'status' => RegistrationStatus::Registered,
                    'registered_at' => now(),
                    'cancelled_at' => null,
                ]);
            } else {
                EventRegistration::create([
                    'user_id' => $user->id,
                    'event_id' => $locked->id,
                    'status' => RegistrationStatus::Registered,
                    'registered_at' => now(),
                ]);
            }

            return null;
        });

        if ($rejected !== null) {
            return redirect()->route('events.show', $event)->with('error', $rejected->rejectionMessage());
        }

        return redirect()
            ->route('events.show', $event)
            ->with('success', 'Berhasil mendaftar. Kegiatan sudah masuk ke riwayatmu.');
    }

    public function destroy(Request $request, CareerEvent $event): RedirectResponse
    {
        $user = $request->user();

        $error = DB::transaction(function () use ($event, $user): ?string {
            // Hanya pendaftaran milik pengguna yang login.
            $registration = EventRegistration::query()
                ->where('user_id', $user->id)
                ->where('event_id', $event->id)
                ->lockForUpdate()
                ->first();

            if ($registration === null || $registration->status !== RegistrationStatus::Registered) {
                return 'Kamu tidak memiliki pendaftaran aktif di kegiatan ini.';
            }

            if ($event->start_at->isPast()) {
                return 'Pendaftaran tidak dapat dibatalkan karena kegiatan sudah dimulai.';
            }

            $registration->update([
                'status' => RegistrationStatus::Cancelled,
                'cancelled_at' => now(),
            ]);

            return null;
        });

        if ($error !== null) {
            return redirect()->route('events.show', $event)->with('error', $error);
        }

        return redirect()
            ->route('events.show', $event)
            ->with('success', 'Pendaftaran berhasil dibatalkan.');
    }

    public function join(Request $request, CareerEvent $event): RedirectResponse
    {
        $registration = EventRegistration::query()
            ->where('user_id', $request->user()->id)
            ->where('event_id', $event->id)
            ->first();

        $reason = $event->joinBlockReason($registration);
        if ($reason !== null) {
            return redirect()->route('events.show', $event)->with('error', $reason);
        }

        if ($registration->joined_at === null) {
            $registration->update(['joined_at' => now()]);
        }

        return redirect()->away($event->meeting_url);
    }
}
