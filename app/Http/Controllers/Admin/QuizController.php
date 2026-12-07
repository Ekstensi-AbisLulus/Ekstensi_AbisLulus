<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreQuizRequest;
use App\Http\Requests\Admin\UpdateQuizRequest;
use App\Models\LearningMaterial;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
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
                $this->createQuestion($quiz, $item, $i + 1);
            }
        });

        return redirect()
            ->route('admin.quizzes.index')
            ->with('success', 'Kuis berhasil ditambahkan.');
    }

    public function show(Request $request, Quiz $quiz): View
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

        // Daftar percobaan selesai (PBI-41): nama peserta saja, nomor percobaan lewat subquery (tanpa N+1).
        $search = trim((string) $request->input('search'));
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

        $attempts = $quiz->attempts()
            ->whereNotNull('completed_at')
            ->with('user:id,name')
            ->select('quiz_attempts.*')
            ->addSelect(['attempt_number' => QuizAttempt::attemptNumberSubquery()])
            ->when($search !== '', fn (Builder $query) => $query->whereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)))
            ->latest('completed_at')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.quizzes.show', compact('quiz', 'stats', 'attempts', 'search'));
    }

    public function edit(Request $request, Quiz $quiz): View
    {
        Gate::authorize('update', $quiz);

        $quiz->load('questions.options');

        $attemptsCount = $quiz->attempts()->whereNotNull('completed_at')->count();
        $materials = $this->availableMaterials($request->user(), $quiz);

        $selected = old('material_id', $quiz->material_id);
        $selectedMaterialId = $selected !== null && $selected !== '' && $materials->contains('id', (int) $selected)
            ? (int) $selected
            : null;

        return view('admin.quizzes.edit', compact('quiz', 'materials', 'selectedMaterialId', 'attemptsCount'));
    }

    public function update(UpdateQuizRequest $request, Quiz $quiz): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $quiz) {
            $quiz->update([
                'material_id' => filled($data['material_id'] ?? null) ? (int) $data['material_id'] : null,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
            ]);

            $this->syncQuestions($quiz, array_values($data['questions']));

            // Tanggal "Diubah" ikut berganti walau yang berubah hanya soal.
            $quiz->touch();
        });

        return redirect()
            ->route('admin.quizzes.show', $quiz)
            ->with('success', 'Kuis berhasil diperbarui.');
    }

    public function destroy(Quiz $quiz): RedirectResponse
    {
        Gate::authorize('delete', $quiz);

        // Soft delete saja: soal, opsi, percobaan, dan jawaban tetap ada untuk riwayat pengguna.
        $quiz->delete();

        return redirect()
            ->route('admin.quizzes.index')
            ->with('success', 'Kuis berhasil dihapus.');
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
    private function availableMaterials(User $user, ?Quiz $quiz = null): Collection
    {
        $current = $quiz?->material_id
            ? LearningMaterial::withTrashed()->with('course')->find($quiz->material_id)
            : null;

        return $this->manageableMaterials($user)
            ->with('course')
            ->whereDoesntHave('quizzes')
            ->get()
            // Materi yang sedang dipakai kuis yang diedit tetap ditawarkan.
            ->when($current, fn (Collection $materials) => $materials->reject(fn ($m) => $m->id === $current->id)->push($current))
            ->sortBy([
                fn (LearningMaterial $a, LearningMaterial $b) => strcasecmp($a->course?->title ?? "\u{FFFF}", $b->course?->title ?? "\u{FFFF}"),
                fn (LearningMaterial $a, LearningMaterial $b) => $a->sort_order <=> $b->sort_order,
                fn (LearningMaterial $a, LearningMaterial $b) => strcasecmp($a->title, $b->title),
            ])
            ->map(fn (LearningMaterial $material) => [
                'id' => $material->id,
                'label' => ($material->course?->title ?? 'Tanpa kursus').' — '.$material->title
                    .($material->trashed() ? ' (materi dihapus)' : ''),
            ])
            ->values();
    }

    /**
     * @param  array{text: string, options: array<int, array{text: string}>, correct: int|string}  $item
     */
    private function createQuestion(Quiz $quiz, array $item, int $sortOrder): Question
    {
        $question = $quiz->questions()->create([
            'question_text' => $item['text'],
            'sort_order' => $sortOrder,
        ]);

        $this->createOptions($question, $item);

        return $question;
    }

    /**
     * Tepat satu opsi benar per soal, urutan sesuai tampilan.
     *
     * @param  array{options: array<int, array{text: string}>, correct: int|string}  $item
     */
    private function createOptions(Question $question, array $item): void
    {
        foreach (array_values($item['options']) as $j => $option) {
            $question->options()->create([
                'option_text' => $option['text'],
                'is_correct' => $j === (int) $item['correct'],
                'sort_order' => $j + 1,
            ]);
        }
    }

    /**
     * Sinkronisasi soal per baris (PBI-16). Riwayat nilai tidak boleh rusak:
     * soal yang sudah pernah dijawab tidak pernah diubah/dihapus permanen, melainkan di-soft-delete
     * (opsinya utuh) dan diganti baris baru. quiz_attempts & quiz_answers tidak disentuh.
     *
     * @param  list<array{id?: int|string|null, text: string, options: array<int, array{text: string}>, correct: int|string}>  $items
     */
    private function syncQuestions(Quiz $quiz, array $items): void
    {
        $existing = $quiz->questions()->with('options')->get()->keyBy('id');

        $answered = QuizAnswer::query()
            ->whereIn('question_id', $existing->keys())
            ->distinct()
            ->pluck('question_id')
            ->flip();

        $kept = [];

        foreach ($items as $i => $item) {
            $sortOrder = $i + 1;
            $id = filled($item['id'] ?? null) ? (int) $item['id'] : null;
            $question = $id !== null ? $existing->get($id) : null;

            if (! $question) {
                $this->createQuestion($quiz, $item, $sortOrder);

                continue;
            }

            $kept[] = $question->id;

            if ($this->isSameQuestion($question, $item)) {
                if ($question->sort_order !== $sortOrder) {
                    $question->update(['sort_order' => $sortOrder]);
                }

                continue;
            }

            if ($answered->has($question->id)) {
                // Versi lama tetap dibaca riwayat; versi baru dipakai percobaan berikutnya.
                $question->delete();
                $this->createQuestion($quiz, $item, $sortOrder);

                continue;
            }

            // Belum pernah dijawab: aman diperbarui di tempat.
            $question->update(['question_text' => $item['text'], 'sort_order' => $sortOrder]);
            $question->options()->delete();
            $this->createOptions($question, $item);
        }

        foreach ($existing->except($kept) as $removed) {
            $answered->has($removed->id) ? $removed->delete() : $removed->forceDelete();
        }
    }

    /**
     * Teks soal, teks opsi (berurutan), dan posisi kunci sama persis dengan data tersimpan.
     *
     * @param  array{text: string, options: array<int, array{text: string}>, correct: int|string}  $item
     */
    private function isSameQuestion(Question $question, array $item): bool
    {
        $options = $question->options->values();
        $correctIndex = $options->search(fn ($option) => $option->is_correct);

        return $question->question_text === $item['text']
            && $options->pluck('option_text')->all() === array_column(array_values($item['options']), 'text')
            && $correctIndex === (int) $item['correct'];
    }
}
