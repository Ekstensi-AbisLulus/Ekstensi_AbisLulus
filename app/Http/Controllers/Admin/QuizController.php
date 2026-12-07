<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreQuizRequest;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Manajemen Kuis (PRD §7 F5).
 */
class QuizController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Quiz::class);

        $user = $request->user();
        $search = trim((string) $request->input('search'));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        $quizzes = Quiz::query()
            ->with(['material.course', 'creator'])
            ->withCount([
                'questions',
                'attempts' => fn (Builder $query) => $query->whereNotNull('completed_at'),
            ])
            ->when(! $user->isSuperAdmin(), fn (Builder $query) => $query->where('created_by', $user->id))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('title', 'like', $like)
                ->orWhereHas('material', fn (Builder $material) => $material->where('title', 'like', $like))))
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        $showCreator = $user->isSuperAdmin();

        return view('admin.quizzes.index', compact('quizzes', 'search', 'showCreator'));
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Quiz::class);

        $user = $request->user();
        $materials = $this->availableMaterials($user);

        $selected = (int) old('material_id', $request->integer('material'));
        $selectedMaterialId = $materials->contains('id', $selected) ? $selected : null;

        // Untuk membedakan "belum punya materi" dan "semua materi sudah punya kuis".
        $hasAnyMaterial = $materials->isNotEmpty() || $this->manageableMaterials($user)->exists();

        return view('admin.quizzes.create', compact('materials', 'selectedMaterialId', 'hasAnyMaterial'));
    }

    public function store(StoreQuizRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $request) {
            $quiz = Quiz::create([
                'material_id' => $data['material_id'],
                'created_by' => $request->user()->id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
            ]);

            foreach (array_values($data['questions']) as $i => $item) {
                $question = $quiz->questions()->create([
                    'question_text' => $item['text'],
                    'sort_order' => $i + 1,
                ]);

                foreach (array_values($item['options']) as $j => $option) {
                    $question->options()->create([
                        'option_text' => $option['text'],
                        'is_correct' => $j === (int) $item['correct'],
                        'sort_order' => $j + 1,
                    ]);
                }
            }
        });

        return redirect()
            ->route('admin.quizzes.index')
            ->with('success', 'Kuis berhasil ditambahkan.');
    }

    public function show(Quiz $quiz): View
    {
        Gate::authorize('view', $quiz);

        $quiz->load(['material.course', 'creator', 'questions.options'])->loadCount('questions');

        // Ringkasan dari percobaan yang sudah selesai, dalam satu query agregat.
        $summary = $quiz->attempts()
            ->whereNotNull('completed_at')
            ->selectRaw('COUNT(*) as attempts, COUNT(DISTINCT user_id) as participants, AVG(score) as average')
            ->toBase()
            ->first();

        $stats = [
            'attempts' => (int) ($summary->attempts ?? 0),
            'participants' => (int) ($summary->participants ?? 0),
            'average' => $summary?->average !== null ? round((float) $summary->average, 1) : null,
        ];

        return view('admin.quizzes.show', compact('quiz', 'stats'));
    }

    public function edit(Quiz $quiz): View
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-16
        return $this->panelPlaceholder('Manajemen Kuis · Ubah', 'PBI-16');
    }

    public function update(Quiz $quiz): RedirectResponse
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-16
        return $this->notAvailable('PBI-16');
    }

    public function destroy(Quiz $quiz): RedirectResponse
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-17
        return $this->notAvailable('PBI-17');
    }

    /**
     * Materi (belum terhapus) yang boleh dikelola pengguna: admin miliknya, super admin semua.
     *
     * @return Builder<LearningMaterial>
     */
    private function manageableMaterials(User $user): Builder
    {
        return LearningMaterial::query()
            ->when(! $user->isSuperAdmin(), fn (Builder $query) => $query->where('admin_id', $user->id));
    }

    /**
     * Materi yang bisa diberi kuis baru (belum punya kuis aktif), dengan label "Kursus — Materi".
     *
     * @return Collection<int, array{id: int, label: string}>
     */
    private function availableMaterials(User $user): Collection
    {
        return $this->manageableMaterials($user)
            ->with('course')
            ->whereDoesntHave('quizzes')
            ->get()
            ->sortBy([
                fn (LearningMaterial $a, LearningMaterial $b) => strcasecmp($a->course?->title ?? "\u{FFFF}", $b->course?->title ?? "\u{FFFF}"),
                fn (LearningMaterial $a, LearningMaterial $b) => $a->sort_order <=> $b->sort_order,
                fn (LearningMaterial $a, LearningMaterial $b) => strcasecmp($a->title, $b->title),
            ])
            ->map(fn (LearningMaterial $material) => [
                'id' => $material->id,
                'label' => ($material->course?->title ?? 'Tanpa kursus').' — '.$material->title,
            ])
            ->values();
    }
}
