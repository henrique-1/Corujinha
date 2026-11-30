<?php

namespace App\Http\Controllers\Student;

use App\Events\MissionGroupUpdated;
use App\Http\Controllers\Controller;
use App\Models\ClassroomGroup;
use App\Models\MissionCard;
use App\Models\MissionSubmission;
use App\Services\BroadcastService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MissionPlayerController extends Controller
{
    /**
     * Exibe o Cartão de Desafio e os Cartões de Pista para o grupo/dupla resolver a missão.
     */
    public function play(Request $request, string $playCode): View|RedirectResponse
    {
        $resolved = $this->resolvePlayContext($request, $playCode);
        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }

        [$group, $submission] = $resolved;

        if ($submission->isSubmitted()) {
            return redirect()->route('estudante.jogar.result', $group->play_code);
        }

        $group->load(['classroom.missionProposal', 'theme', 'cards']);
        $submission->load('members');

        return view('estudante.missoes.jogar', [
            'group' => $group,
            'submission' => $submission,
            'challengeCards' => $group->cards->where('type', MissionCard::TYPE_CHALLENGE),
            'clueCards' => $group->cards->where('type', MissionCard::TYPE_CLUE),
            'solutionCards' => collect(),
            'playerName' => session('mission_player_name'),
        ]);
    }

    /**
     * Registra a resposta do grupo/dupla e desbloqueia as Cartas de Solução.
     */
    public function submit(Request $request, string $playCode): RedirectResponse
    {
        $resolved = $this->resolvePlayContext($request, $playCode);
        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }

        [$group, $submission] = $resolved;

        if ($submission->isSubmitted()) {
            return redirect()->route('estudante.jogar.result', $group->play_code);
        }

        $validated = $request->validate([
            'answer_text' => ['required', 'string', 'min:3', 'max:15000'],
            'used_clues' => ['nullable', 'array'],
            'used_clues.*' => ['string'],
            'clue_responses' => ['nullable', 'array'],
        ], [
            'answer_text.required' => 'Registre a resposta da dupla/grupo antes de conferir a solução.',
            'answer_text.min' => 'Escreva uma resposta mais completa antes de enviar.',
        ]);

        $submission->update([
            'status' => MissionSubmission::STATUS_SUBMITTED,
            'answer_text' => trim($validated['answer_text']),
            'used_clues' => $validated['used_clues'] ?? [],
            'clue_responses' => $validated['clue_responses'] ?? [],
            'completed_at' => now(),
        ]);

        BroadcastService::dispatch(new MissionGroupUpdated($group, 'submission_completed'));

        return redirect()->route('estudante.jogar.result', $group->play_code)
            ->with('success', 'Resposta registrada! Agora vocês podem conferir a solução.');
    }

    /**
     * Exibe a resposta enviada e desbloqueia as Cartas de Solução.
     */
    public function result(Request $request, string $playCode): View|RedirectResponse
    {
        $resolved = $this->resolvePlayContext($request, $playCode);
        if ($resolved instanceof RedirectResponse) {
            return $resolved;
        }

        [$group, $submission] = $resolved;

        if (! $submission->isSubmitted()) {
            return redirect()->route('estudante.jogar.play', $group->play_code);
        }

        $group->load(['classroom.missionProposal', 'theme', 'cards']);
        $submission->load('members');

        return view('estudante.missoes.jogar', [
            'group' => $group,
            'submission' => $submission,
            'challengeCards' => $group->cards->where('type', MissionCard::TYPE_CHALLENGE),
            'clueCards' => $group->cards->where('type', MissionCard::TYPE_CLUE),
            'solutionCards' => $group->cards->where('type', MissionCard::TYPE_SOLUTION),
            'playerName' => session('mission_player_name'),
        ]);
    }

    /**
     * @return array{0: ClassroomGroup, 1: MissionSubmission}|RedirectResponse
     */
    private function resolvePlayContext(Request $request, string $playCode): array|RedirectResponse
    {
        $normalizedCode = strtoupper(trim($playCode));
        $group = ClassroomGroup::with('classroom')
            ->where('play_code', $normalizedCode)
            ->first();

        if (! $group || ! $group->isPublished() || ! $group->classroom) {
            return redirect()->route('estudante.entrar')->withErrors([
                'code' => 'Missão não encontrada ou ainda não publicada.',
            ]);
        }

        $submissionId = session('mission_submission_id');
        $submission = $submissionId
            ? MissionSubmission::where('id', $submissionId)
                ->where('classroom_group_id', $group->id)
                ->first()
            : null;

        if ((int) session('mission_play_group_id') !== (int) $group->id || ! $submission) {
            return redirect()->route('estudante.entrar', ['code' => $group->play_code])
                ->with('info', 'Informe seu nome para entrar na missão.');
        }

        return [$group, $submission];
    }
}
