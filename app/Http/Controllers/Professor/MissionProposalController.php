<?php

namespace App\Http\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Models\MissionProposal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class MissionProposalController extends Controller
{
    /**
     * Lista as propostas da Oficina de Missões do professor.
     */
    public function index(): View
    {
        $proposals = Auth::user()->missionProposals()
            ->withCount(['themes', 'classrooms'])
            ->latest()
            ->paginate(10);

        return view('professor.missoes.index', compact('proposals'));
    }

    /**
     * Formulário de criação de proposta de missão.
     */
    public function create(): View
    {
        return view('professor.missoes.create');
    }

    /**
     * Salva uma nova proposta e seus temas de missão.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateProposal($request);

        DB::transaction(function () use ($validated): void {
            $proposal = MissionProposal::create([
                'user_id' => Auth::id(),
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'is_active' => true,
            ]);

            foreach ($validated['themes'] as $index => $themeData) {
                $proposal->themes()->create([
                    'title' => trim($themeData['title']),
                    'description' => trim($themeData['description']),
                    'icon' => isset($themeData['icon']) && trim((string) $themeData['icon']) !== '' ? trim((string) $themeData['icon']) : null,
                    'position' => $index,
                ]);
            }
        });

        return redirect()->route('professor.missoes.index')
            ->with('success', 'Proposta de Oficina de Missões criada com sucesso!');
    }

    /**
     * Formulário de edição de proposta de missão.
     */
    public function edit(MissionProposal $missao): View
    {
        $this->authorizeProposal($missao);
        $missao->load('themes');

        return view('professor.missoes.edit', ['proposal' => $missao]);
    }

    /**
     * Atualiza uma proposta e sincroniza seus temas de missão.
     */
    public function update(Request $request, MissionProposal $missao): RedirectResponse
    {
        $this->authorizeProposal($missao);
        $validated = $this->validateProposal($request);

        DB::transaction(function () use ($missao, $validated): void {
            $missao->update([
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
            ]);

            $existingThemes = $missao->themes()->get()->keyBy('uuid');
            $keptIds = [];

            foreach ($validated['themes'] as $index => $themeData) {
                $themeUuid = $themeData['uuid'] ?? null;
                $payload = [
                    'title' => trim($themeData['title']),
                    'description' => trim($themeData['description']),
                    'icon' => isset($themeData['icon']) && trim((string) $themeData['icon']) !== '' ? trim((string) $themeData['icon']) : null,
                    'position' => $index,
                ];

                if ($themeUuid && $existingThemes->has($themeUuid)) {
                    $theme = $existingThemes->get($themeUuid);
                    $theme->update($payload);
                    $keptIds[] = $theme->id;
                } else {
                    $created = $missao->themes()->create($payload);
                    $keptIds[] = $created->id;
                }
            }

            $missao->themes()->whereNotIn('id', $keptIds)->delete();
        });

        return redirect()->route('professor.missoes.index')
            ->with('success', 'Proposta de Oficina de Missões atualizada com sucesso!');
    }

    /**
     * Exclui uma proposta de missão do professor.
     */
    public function destroy(MissionProposal $missao): RedirectResponse
    {
        $this->authorizeProposal($missao);

        if ($missao->classrooms()->exists()) {
            return back()->with('error', 'Não é possível excluir uma proposta que está vinculada a salas de aula.');
        }

        $missao->delete();

        return redirect()->route('professor.missoes.index')
            ->with('success', 'Proposta removida com sucesso.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProposal(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'themes' => ['required', 'array', 'min:1'],
            'themes.*.uuid' => ['nullable', 'string'],
            'themes.*.title' => ['required', 'string', 'max:255'],
            'themes.*.description' => ['required', 'string', 'max:2000'],
            'themes.*.icon' => ['nullable', 'string', 'max:16'],
        ], [
            'title.required' => 'Informe o título da proposta.',
            'themes.required' => 'Adicione pelo menos um tema de missão.',
            'themes.min' => 'Adicione pelo menos um tema de missão.',
            'themes.*.title.required' => 'Todos os temas de missão precisam de um título.',
            'themes.*.description.required' => 'Todos os temas de missão precisam de uma descrição do que deve ser feito.',
        ]);
    }

    private function authorizeProposal(MissionProposal $proposal): void
    {
        if ($proposal->user_id !== Auth::id() && ! Auth::user()->isSuperAdmin()) {
            abort(403, 'Você não tem permissão para acessar esta proposta.');
        }
    }
}
