<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreAdminRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(): View
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-27
        return $this->panelPlaceholder('Manajemen Akun Admin', 'PBI-27');
    }

    public function create(): View
    {
        Gate::authorize('create', User::class);

        return view('super-admin.admins.create');
    }

    /**
     * PBI-26: buat akun admin baru (selalu role admin & status active) beserta baris user_profiles kosong.
     */
    public function store(StoreAdminRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        DB::transaction(function () use ($request): void {
            $admin = User::create([
                ...$request->safe()->only(['name', 'email', 'password']),
                'role' => UserRole::Admin,
                'status' => UserStatus::Active,
            ]);

            $admin->profile()->create();
        });

        return redirect()
            ->route('super-admin.admins.index')
            ->with('success', 'Akun admin berhasil dibuat. Sampaikan email dan password ke admin terkait.');
    }

    public function show(User $admin): View
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-26–29
        return $this->panelPlaceholder('Manajemen Akun Admin · Detail', 'PBI-26–29');
    }

    public function edit(User $admin): View
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-26–29
        return $this->panelPlaceholder('Manajemen Akun Admin · Ubah', 'PBI-26–29');
    }

    public function update(User $admin): RedirectResponse
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-26–29
        return $this->notAvailable('PBI-26–29');
    }

    public function destroy(User $admin): RedirectResponse
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-26–29
        return $this->notAvailable('PBI-26–29');
    }
}
