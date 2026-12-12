<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SuperAdmin\StoreAdminRequest;
use App\Http\Requests\SuperAdmin\UpdateAdminRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) ($request->input('search') ?? $request->input('q')));
        $selectedStatus = trim((string) $request->input('status'));

        if (! in_array($selectedStatus, UserStatus::values(), true)) {
            $selectedStatus = '';
        }

        $admins = User::query()
            ->where('role', UserRole::Admin)
            ->with('profile')
            ->withCount(['courses', 'materials', 'quizzes', 'events'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$this->escapeLike($search).'%';

                $query->where(function (Builder $sub) use ($pattern): void {
                    $sub->where('name', 'like', $pattern)
                        ->orWhere('email', 'like', $pattern);
                });
            })
            ->when($selectedStatus !== '', fn (Builder $query) => $query->where('status', $selectedStatus))
            ->latest('created_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('super-admin.admins.index', [
            'admins' => $admins,
            'statuses' => UserStatus::options(),
            'search' => $search,
            'selectedStatus' => $selectedStatus,
        ]);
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
        $this->ensureIsAdmin($admin);
        Gate::authorize('view', $admin);

        $admin->load('profile')->loadCount(['courses', 'materials', 'quizzes', 'events']);

        $recentContents = $this->recentContentsFor($admin);

        return view('super-admin.admins.show', [
            'admin' => $admin,
            'recentContents' => $recentContents,
        ]);
    }

    public function edit(User $admin): View
    {
        $this->ensureIsAdmin($admin);
        Gate::authorize('update', $admin);

        return view('super-admin.admins.edit', [
            'admin' => $admin,
            'statuses' => UserStatus::options(),
        ]);
    }

    public function update(UpdateAdminRequest $request, User $admin): RedirectResponse
    {
        $this->ensureIsAdmin($admin);
        Gate::authorize('update', $admin);

        $newPassword = $request->validated('password');
        $passwordChanged = filled($newPassword);

        $admin->fill([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'status' => UserStatus::from($request->validated('status')),
        ]);

        if ($passwordChanged) {
            $admin->password = $newPassword;
            $admin->setRememberToken(Str::random(60));
        }

        $admin->save();

        if ($passwordChanged) {
            $this->invalidateDatabaseSessions($admin);
        }

        return redirect()
            ->route('super-admin.admins.index')
            ->with('success', 'Akun admin berhasil diperbarui.');
    }

    public function destroy(User $admin): RedirectResponse
    {
        $this->ensureIsAdmin($admin);

        // TODO: placeholder, ganti saat mengerjakan PBI-29
        return $this->notAvailable('PBI-29');
    }

    /**
     * Pastikan route parameter {admin} benar-benar akun ber-role admin; ID user lain menghasilkan 404.
     */
    private function ensureIsAdmin(User $admin): void
    {
        abort_unless($admin->isAdmin(), 404);
    }

    /**
     * Ambil maksimal 5 konten terbaru milik admin lintas kursus, materi, kuis, dan kegiatan.
     *
     * @return Collection<int, array{type: string, badge: string, title: string, created_at: Carbon|null, url: string, id: int}>
     */
    private function recentContentsFor(User $admin): Collection
    {
        $courses = $admin->courses()
            ->select(['id', 'title', 'created_at'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn ($item): array => [
                'type' => 'Kursus',
                'badge' => 'bg-primary-subtle text-primary-emphasis border border-primary-subtle',
                'title' => $item->title,
                'created_at' => $item->created_at,
                'url' => route('admin.courses.show', $item),
                'id' => $item->id,
            ]);

        $materials = $admin->materials()
            ->select(['id', 'title', 'created_at'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn ($item): array => [
                'type' => 'Materi',
                'badge' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
                'title' => $item->title,
                'created_at' => $item->created_at,
                'url' => route('admin.materials.show', $item),
                'id' => $item->id,
            ]);

        $quizzes = $admin->quizzes()
            ->select(['id', 'title', 'created_at'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn ($item): array => [
                'type' => 'Kuis',
                'badge' => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
                'title' => $item->title,
                'created_at' => $item->created_at,
                'url' => route('admin.quizzes.show', $item),
                'id' => $item->id,
            ]);

        $events = $admin->events()
            ->select(['id', 'title', 'created_at'])
            ->latest('created_at')
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(fn ($item): array => [
                'type' => 'Kegiatan',
                'badge' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
                'title' => $item->title,
                'created_at' => $item->created_at,
                'url' => route('admin.events.show', $item),
                'id' => $item->id,
            ]);

        return collect()
            ->concat($courses)
            ->concat($materials)
            ->concat($quizzes)
            ->concat($events)
            ->sortByDesc(fn (array $item): array => [$item['created_at']?->getTimestamp() ?? 0, $item['id']])
            ->take(5)
            ->values();
    }

    /**
     * Hapus sesi database milik admin ketika password direset agar sesi lama tidak dapat dipakai.
     * Aman pada driver non-database (mis. array saat testing).
     */
    private function invalidateDatabaseSessions(User $admin): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $table = (string) config('session.table', 'sessions');
        $connection = config('session.connection');

        if (! Schema::connection($connection)->hasTable($table)) {
            return;
        }

        DB::connection($connection)
            ->table($table)
            ->where('user_id', $admin->id)
            ->delete();
    }

    /**
     * Escape karakter wildcard LIKE agar "%" dan "_" dicari sebagai teks biasa.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
