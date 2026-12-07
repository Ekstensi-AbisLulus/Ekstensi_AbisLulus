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
    public function index(): View
    {
        // TODO: placeholder — ganti saat mengerjakan PBI-15
        return $this->panelPlaceholder('Manajemen Kuis', 'PBI-15');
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
        // TODO: placeholder — ganti saat mengerjakan PBI-15
        return $this->panelPlaceholder('Manajemen Kuis · Detail', 'PBI-15');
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
