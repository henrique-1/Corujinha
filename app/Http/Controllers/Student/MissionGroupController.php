<?php

namespace App\Http\Controllers\Student;

use App\Events\MissionCardSynced;
use App\Events\MissionGroupUpdated;
use App\Http\Controllers\Controller;
use App\Models\ClassroomGroup;
use App\Models\MissionCard;
use App\Services\BroadcastService;
use App\Services\RichTextSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MissionGroupController extends Controller
{
    /**
     * Exibe o espaço de trabalho do grupo criador (escolha de tema + cartões).
     */
    public function workspace(Request $request, string $joinCode): View|RedirectResponse
    {
        $group = $this->resolveAuthorizedGroup($request, $joinCode);
        if ($group instanceof RedirectResponse) {
            return $group;
        }

        $group->load([
            'classroom.missionProposal.themes',
            'theme',
            'members',
            'cards',
        ]);

        return view('estudante.missoes.workspace', [
            'group' => $group,
            'classroom' => $group->classroom,
            'proposal' => $group->classroom->missionProposal,
            'memberName' => session('mission_member_name'),
        ]);
    }

    /**
     * Exibe a pré-visualização da missão como os colegas verão ao jogar (antes ou depois de publicar).
     */
    public function preview(Request $request, string $joinCode): View|RedirectResponse
    {
        $group = $this->resolveAuthorizedGroup($request, $joinCode);
        if ($group instanceof RedirectResponse) {
            return $group;
        }

        if ($group->mission_theme_id === null) {
            return redirect()->route('estudante.grupo.workspace', $group->join_code)
                ->with('error', 'Selecione um tema de missão antes de pré-visualizar.');
        }

        $group->load(['classroom.missionProposal', 'theme', 'cards']);

        return view('estudante.missoes.jogar', [
            'group' => $group,
            'submission' => null,
            'isPreview' => true,
            'challengeCards' => $group->cards->where('type', MissionCard::TYPE_CHALLENGE),
            'clueCards' => $group->cards->where('type', MissionCard::TYPE_CLUE),
            'solutionCards' => $group->cards->where('type', MissionCard::TYPE_SOLUTION),
            'playerName' => session('mission_member_name'),
        ]);
    }

    /**
     * Seleciona o tema da missão (trava a escolha para o grupo).
     */
    public function selectTheme(Request $request, string $joinCode): RedirectResponse
    {
        $group = $this->resolveAuthorizedGroup($request, $joinCode);
        if ($group instanceof RedirectResponse) {
            return $group;
        }

        $group->load('classroom.missionProposal.themes');

        if ($group->hasLockedTheme()) {
            return back()->with('error', 'O tema deste grupo já foi selecionado e travado. Peça ao professor para resetar caso precise mudar.');
        }

        $validated = $request->validate([
            'mission_theme_uuid' => ['required', 'string'],
        ], [
            'mission_theme_uuid.required' => 'Escolha um tema de missão para começar.',
        ]);

        $theme = $group->classroom->missionProposal?->themes()
            ->where('uuid', $validated['mission_theme_uuid'])
            ->first();

        if (! $theme) {
            return back()->withErrors(['mission_theme_uuid' => 'Tema de missão inválido para esta proposta.']);
        }

        DB::transaction(function () use ($group, $theme): void {
            $group->update([
                'mission_theme_id' => $theme->id,
                'status' => ClassroomGroup::STATUS_DRAFTING,
            ]);

            if ($group->cards()->count() === 0) {
                $group->cards()->create([
                    'type' => MissionCard::TYPE_CHALLENGE,
                    'card_mode' => MissionCard::MODE_TEXT,
                    'title' => 'O Desafio',
                    'content' => '',
                    'position' => 0,
                ]);
                $group->cards()->create([
                    'type' => MissionCard::TYPE_CLUE,
                    'card_mode' => MissionCard::MODE_TEXT,
                    'title' => 'Pista 1',
                    'content' => '',
                    'position' => 0,
                ]);
                $group->cards()->create([
                    'type' => MissionCard::TYPE_SOLUTION,
                    'card_mode' => MissionCard::MODE_TEXT,
                    'title' => 'Solução',
                    'content' => '',
                    'position' => 0,
                ]);
            }
        });

        BroadcastService::dispatch(new MissionGroupUpdated($group, 'theme_selected'));
        BroadcastService::dispatch(new MissionCardSynced(
            $group,
            'theme_selected',
            $request->header('X-Mission-Client-Id'),
            session('mission_member_name')
        ));

        return redirect()->route('estudante.grupo.workspace', $group->join_code)
            ->with('success', "Tema \"{$theme->title}\" selecionado! Agora construam o Cartão de Desafio, os Cartões de Pista e as Cartas de Solução.");
    }

    /**
     * Salva rascunho ou atualiza os cartões do grupo (inclusive após publicação).
     */
    public function saveCards(Request $request, string $joinCode): RedirectResponse
    {
        $group = $this->resolveAuthorizedGroup($request, $joinCode);
        if ($group instanceof RedirectResponse) {
            return $group;
        }

        if ($group->mission_theme_id === null) {
            return back()->with('error', 'Selecione um tema de missão antes de salvar os cartões.');
        }

        $validated = $this->validateCards($request);
        $this->persistGroupCards($request, $group, $validated);

        BroadcastService::dispatch(new MissionGroupUpdated($group, 'cards_saved'));

        return redirect()->route('estudante.grupo.workspace', $group->join_code)
            ->with('success', 'Cartões salvos com sucesso!');
    }

    /**
     * Salva os cartões e publica a missão, gerando o código único para outros alunos jogarem.
     */
    public function publish(Request $request, string $joinCode): RedirectResponse
    {
        $group = $this->resolveAuthorizedGroup($request, $joinCode);
        if ($group instanceof RedirectResponse) {
            return $group;
        }

        if ($group->mission_theme_id === null) {
            return back()->with('error', 'Selecione um tema de missão antes de publicar.');
        }

        $validated = $this->validateCards($request);

        DB::transaction(function () use ($request, $group, $validated): void {
            $this->persistGroupCards($request, $group, $validated);

            $updates = [
                'status' => ClassroomGroup::STATUS_PUBLISHED,
                'published_at' => $group->published_at ?? now(),
            ];

            if (empty($group->play_code)) {
                $updates['play_code'] = ClassroomGroup::generateUniquePlayCode();
            }

            $group->update($updates);
        });

        $group->refresh();
        BroadcastService::dispatch(new MissionGroupUpdated($group, 'published'));
        BroadcastService::dispatch(new MissionCardSynced(
            $group,
            'published',
            $request->header('X-Mission-Client-Id'),
            session('mission_member_name')
        ));

        return redirect()->route('estudante.grupo.workspace', $group->join_code)
            ->with('success', "Missão publicada! Compartilhem o código {$group->play_code} para outros alunos resolverem.");
    }

    /**
     * Serve a imagem anexa de um cartão de missão de forma autorizada.
     */
    public function showCardImage(Request $request, MissionCard $card): StreamedResponse
    {
        if (! $card->hasImage() || ! Storage::disk('local')->exists($card->image_path)) {
            abort(404);
        }

        $group = $card->group()->with('classroom')->first();
        if (! $group) {
            abort(404);
        }

        $user = Auth::user();
        $isOwnerOrAdmin = $user && ($user->isSuperAdmin() || $group->classroom?->user_id === $user->id);
        $isCreatorSession = (int) session('mission_group_id') === (int) $group->id;
        $isPlayerSession = (int) session('mission_play_group_id') === (int) $group->id;

        // Jogador só pode ver imagem da carta de solução após enviar a resposta
        if ($isPlayerSession && ! $isCreatorSession && ! $isOwnerOrAdmin && $card->type === MissionCard::TYPE_SOLUTION) {
            $submissionId = session('mission_submission_id');
            $submission = $submissionId ? $group->submissions()->where('id', $submissionId)->first() : null;
            if (! $submission || ! $submission->isSubmitted()) {
                abort(403);
            }
        }

        if (! $isOwnerOrAdmin && ! $isCreatorSession && ! $isPlayerSession) {
            abort(403);
        }

        return Storage::disk('local')->response($card->image_path);
    }

    /**
     * Atualiza o título do desafio de forma granular e sincroniza via Reverb.
     */
    public function updateTitle(Request $request, string $joinCode): JsonResponse
    {
        $group = $this->resolveAuthorizedGroupJson($joinCode);
        if ($group instanceof JsonResponse) {
            return $group;
        }

        $validated = $request->validate([
            'challenge_title' => ['nullable', 'string', 'max:255'],
        ]);

        $group->update([
            'challenge_title' => trim((string) ($validated['challenge_title'] ?? '')) ?: null,
            'status' => $group->isPublished() ? ClassroomGroup::STATUS_PUBLISHED : ClassroomGroup::STATUS_DRAFTING,
        ]);

        $clientId = $this->extractClientId($request);
        $actorName = session('mission_member_name');

        BroadcastService::dispatch(new MissionCardSynced($group, 'title_updated', $clientId, $actorName));

        return response()->json([
            'ok' => true,
            'challenge_title' => $group->challenge_title,
        ]);
    }

    /**
     * Adiciona um novo cartão (pista ou solução) e transmite via Reverb.
     */
    public function storeCard(Request $request, string $joinCode): JsonResponse
    {
        $group = $this->resolveAuthorizedGroupJson($joinCode);
        if ($group instanceof JsonResponse) {
            return $group;
        }

        if ($group->mission_theme_id === null) {
            return response()->json(['error' => 'Selecione um tema antes de adicionar cartões.'], 422);
        }

        $validated = $request->validate([
            'type' => ['required', 'string', 'in:clue,solution'],
        ]);

        $type = $validated['type'];
        $count = $group->cards()->where('type', $type)->count();

        $card = $group->cards()->create([
            'type' => $type,
            'card_mode' => MissionCard::MODE_TEXT,
            'title' => $type === MissionCard::TYPE_CLUE ? 'Pista '.($count + 1) : 'Carta de Solução '.($count + 1),
            'content' => '',
            'position' => $count,
        ]);

        $payload = MissionCardSynced::serializeCard($card);
        $clientId = $this->extractClientId($request);
        $actorName = session('mission_member_name');

        BroadcastService::dispatch(new MissionCardSynced($group, 'card_created', $clientId, $actorName, $payload));
        BroadcastService::dispatch(new MissionGroupUpdated($group, 'cards_saved'));

        return response()->json([
            'ok' => true,
            'card' => $payload,
        ], 201);
    }

    /**
     * Atualiza um único cartão de forma granular e sincroniza via Reverb.
     */
    public function updateCard(Request $request, string $joinCode, MissionCard $card): JsonResponse
    {
        $group = $this->resolveAuthorizedGroupJson($joinCode);
        if ($group instanceof JsonResponse) {
            return $group;
        }

        if ((int) $card->classroom_group_id !== (int) $group->id) {
            return response()->json(['error' => 'Cartão não encontrado neste grupo.'], 404);
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'card_mode' => ['nullable', 'string', 'in:text,choice,ordering'],
            'content' => ['nullable', 'string', 'max:30000'],
            'allow_multiple' => ['nullable', 'boolean'],
            'options' => ['nullable', 'array'],
            'options.*' => ['nullable', 'string', 'max:500'],
            'items' => ['nullable', 'array'],
            'items.*' => ['nullable', 'string', 'max:500'],
            'columns' => ['nullable', 'array'],
            'columns.*.title' => ['nullable', 'string', 'max:255'],
            'columns.*.body' => ['nullable', 'string', 'max:5000'],
            'tables' => ['nullable', 'array'],
            'tables.*.caption' => ['nullable', 'string', 'max:255'],
            'tables.*.rows' => ['nullable', 'array'],
            'tables.*.rows.*' => ['nullable', 'array'],
            'tables.*.rows.*.*' => ['nullable', 'string', 'max:500'],
            'remove_image' => ['nullable', 'boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        $imagePath = $card->image_path;
        if (! empty($validated['remove_image']) && $imagePath) {
            Storage::disk('local')->delete($imagePath);
            $imagePath = null;
        }
        if ($request->hasFile('image')) {
            if ($imagePath) {
                Storage::disk('local')->delete($imagePath);
            }
            $imagePath = $request->file('image')->store("mission-cards/{$group->uuid}", 'local');
        }

        $rawMode = $validated['card_mode'] ?? ($card->card_mode ?? MissionCard::MODE_TEXT);
        $cardMode = $card->type === MissionCard::TYPE_CLUE && in_array($rawMode, [MissionCard::MODE_TEXT, MissionCard::MODE_CHOICE, MissionCard::MODE_ORDERING], true)
            ? $rawMode
            : MissionCard::MODE_TEXT;

        $extraData = $card->extra_data;
        if ($card->type === MissionCard::TYPE_CHALLENGE) {
            $columns = collect($validated['columns'] ?? [])
                ->map(fn ($col) => [
                    'title' => trim((string) ($col['title'] ?? '')),
                    'body' => trim((string) ($col['body'] ?? '')),
                ])
                ->filter(fn ($col) => $col['title'] !== '' || $col['body'] !== '')
                ->values()
                ->all();

            $tables = collect($validated['tables'] ?? [])
                ->map(function ($tbl) {
                    $rows = collect($tbl['rows'] ?? [])
                        ->map(fn ($row) => array_map(fn ($cell) => trim((string) $cell), is_array($row) ? $row : []))
                        ->filter(fn ($row) => count($row) > 0)
                        ->values()
                        ->all();

                    return [
                        'caption' => trim((string) ($tbl['caption'] ?? '')),
                        'rows' => $rows,
                    ];
                })
                ->filter(fn ($tbl) => count($tbl['rows']) > 0)
                ->values()
                ->all();

            $extraData = (! empty($columns) || ! empty($tables))
                ? ['columns' => $columns, 'tables' => $tables]
                : null;
        } elseif ($card->type === MissionCard::TYPE_CLUE) {
            if ($cardMode === MissionCard::MODE_CHOICE) {
                $extraData = [
                    'allow_multiple' => ! empty($validated['allow_multiple']),
                    'options' => collect($validated['options'] ?? [])
                        ->map(fn ($opt) => trim((string) $opt))
                        ->filter(fn ($opt) => $opt !== '')
                        ->values()
                        ->all(),
                ];
            } elseif ($cardMode === MissionCard::MODE_ORDERING) {
                $extraData = [
                    'items' => collect($validated['items'] ?? [])
                        ->map(fn ($item) => trim((string) $item))
                        ->filter(fn ($item) => $item !== '')
                        ->values()
                        ->all(),
                ];
            } else {
                $extraData = null;
            }
        }

        $rawContent = (string) ($validated['content'] ?? '');
        $sanitizedContent = $rawContent === ''
            ? ''
            : ($card->type === MissionCard::TYPE_CHALLENGE
                ? (RichTextSanitizer::toEssayHtml($rawContent) ?? '')
                : (RichTextSanitizer::toHtml($rawContent) ?? ''));

        $card->update([
            'card_mode' => $cardMode,
            'title' => isset($validated['title']) && trim((string) $validated['title']) !== '' ? trim((string) $validated['title']) : null,
            'content' => $sanitizedContent,
            'image_path' => $imagePath,
            'extra_data' => $extraData,
        ]);

        $payload = MissionCardSynced::serializeCard($card->fresh());
        $clientId = $this->extractClientId($request);
        $actorName = session('mission_member_name');

        BroadcastService::dispatch(new MissionCardSynced($group, 'card_updated', $clientId, $actorName, $payload));
        BroadcastService::dispatch(new MissionGroupUpdated($group, 'cards_saved'));

        return response()->json([
            'ok' => true,
            'card' => $payload,
        ]);
    }

    /**
     * Remove um cartão específico (mantendo pelo menos 1 pista e 1 solução).
     */
    public function destroyCard(Request $request, string $joinCode, MissionCard $card): JsonResponse
    {
        $group = $this->resolveAuthorizedGroupJson($joinCode);
        if ($group instanceof JsonResponse) {
            return $group;
        }

        if ((int) $card->classroom_group_id !== (int) $group->id) {
            return response()->json(['error' => 'Cartão não encontrado neste grupo.'], 404);
        }

        if ($card->type === MissionCard::TYPE_CHALLENGE) {
            return response()->json(['error' => 'O Cartão de Desafio não pode ser removido.'], 422);
        }

        if ($group->cards()->where('type', $card->type)->count() <= 1) {
            return response()->json(['error' => 'É necessário manter pelo menos 1 cartão deste tipo.'], 422);
        }

        $deletedPayload = ['uuid' => $card->uuid, 'type' => $card->type];
        if ($card->image_path) {
            Storage::disk('local')->delete($card->image_path);
        }
        $card->delete();

        $clientId = $this->extractClientId($request);
        $actorName = session('mission_member_name');

        BroadcastService::dispatch(new MissionCardSynced($group, 'card_deleted', $clientId, $actorName, $deletedPayload));
        BroadcastService::dispatch(new MissionGroupUpdated($group, 'cards_saved'));

        return response()->json([
            'ok' => true,
            'deleted_uuid' => $deletedPayload['uuid'],
        ]);
    }

    /**
     * Transmite o foco de edição atual para exibir o soft-lock visual aos colegas.
     */
    public function broadcastFocus(Request $request, string $joinCode): JsonResponse
    {
        $group = $this->resolveAuthorizedGroupJson($joinCode);
        if ($group instanceof JsonResponse) {
            return $group;
        }

        $validated = $request->validate([
            'target_key' => ['nullable', 'string', 'max:120'],
            'active' => ['required', 'boolean'],
        ]);

        $clientId = $this->extractClientId($request);
        $actorName = session('mission_member_name');

        BroadcastService::dispatch(new MissionCardSynced(
            $group,
            'editing_focus',
            $clientId,
            $actorName,
            null,
            [
                'target_key' => $validated['target_key'] ?? null,
                'active' => (bool) $validated['active'],
            ]
        ));

        return response()->json(['ok' => true]);
    }

    /**
     * Retransmite seleções de ações (ex.: escolha de tema) em tempo real para os colegas do grupo.
     */
    public function broadcastSelection(Request $request, string $joinCode): JsonResponse
    {
        $group = $this->resolveAuthorizedGroupJson($joinCode);
        if ($group instanceof JsonResponse) {
            return $group;
        }

        $validated = $request->validate([
            'selection_type' => ['required', 'string', 'in:theme'],
            'value' => ['required', 'string', 'max:120'],
        ]);

        $clientId = $this->extractClientId($request);
        $actorName = session('mission_member_name');

        BroadcastService::dispatch(new MissionCardSynced(
            $group,
            'editing_selection',
            $clientId,
            $actorName,
            null,
            [
                'selection_type' => $validated['selection_type'],
                'value' => $validated['value'],
            ]
        ));

        return response()->json(['ok' => true]);
    }

    /**
     * Retransmite a posição relativa do cursor e o campo atual para exibição em tempo real aos colegas.
     */
    public function broadcastCursor(Request $request, string $joinCode): JsonResponse
    {
        $group = $this->resolveAuthorizedGroupJson($joinCode);
        if ($group instanceof JsonResponse) {
            return $group;
        }

        $validated = $request->validate([
            'x_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'y_pct' => ['required', 'numeric', 'min:0', 'max:100'],
            'field_hint' => ['nullable', 'string', 'max:120'],
        ]);

        $clientId = $this->extractClientId($request);
        $actorName = session('mission_member_name');

        BroadcastService::dispatch(new MissionCardSynced(
            $group,
            'editing_cursor',
            $clientId,
            $actorName,
            null,
            [
                'x_pct' => round((float) $validated['x_pct'], 2),
                'y_pct' => round((float) $validated['y_pct'], 2),
                'field_hint' => $validated['field_hint'] ?? null,
            ]
        ));

        return response()->json(['ok' => true]);
    }

    private function extractClientId(Request $request): ?string
    {
        $clientId = $request->header('X-Mission-Client-Id') ?? $request->input('client_id');

        return is_string($clientId) && trim($clientId) !== '' ? substr(trim($clientId), 0, 64) : null;
    }

    private function resolveAuthorizedGroupJson(string $joinCode): ClassroomGroup|JsonResponse
    {
        $normalizedCode = strtoupper(trim($joinCode));
        $group = ClassroomGroup::with('classroom')->where('join_code', $normalizedCode)->first();

        if (! $group || ! $group->classroom || ! $group->classroom->isMissionMode()) {
            return response()->json(['error' => 'Grupo não encontrado.'], 404);
        }

        $availability = $group->classroom->accessAvailability();
        if (! $availability['available']) {
            return response()->json(['error' => $availability['message']], 403);
        }

        if ((int) session('mission_group_id') !== (int) $group->id) {
            return response()->json(['error' => 'Sessão do grupo não autorizada.'], 403);
        }

        return $group;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCards(Request $request): array
    {
        return $request->validate([
            'challenge_title' => ['required', 'string', 'max:255'],
            'challenge' => ['required', 'array'],
            'challenge.uuid' => ['nullable', 'string'],
            'challenge.title' => ['nullable', 'string', 'max:255'],
            'challenge.content' => ['required', 'string', 'max:30000'],
            'challenge.remove_image' => ['nullable', 'boolean'],
            'challenge.image' => ['nullable', 'image', 'max:4096'],
            'challenge.columns' => ['nullable', 'array'],
            'challenge.columns.*.title' => ['nullable', 'string', 'max:255'],
            'challenge.columns.*.body' => ['nullable', 'string', 'max:5000'],
            'challenge.tables' => ['nullable', 'array'],
            'challenge.tables.*.caption' => ['nullable', 'string', 'max:255'],
            'challenge.tables.*.rows' => ['nullable', 'array'],
            'challenge.tables.*.rows.*' => ['nullable', 'array'],
            'challenge.tables.*.rows.*.*' => ['nullable', 'string', 'max:500'],
            'clues' => ['required', 'array', 'min:1'],
            'clues.*.uuid' => ['nullable', 'string'],
            'clues.*.card_mode' => ['nullable', 'string', 'in:text,choice,ordering'],
            'clues.*.title' => ['nullable', 'string', 'max:255'],
            'clues.*.content' => ['required', 'string', 'max:15000'],
            'clues.*.allow_multiple' => ['nullable', 'boolean'],
            'clues.*.options' => ['nullable', 'array'],
            'clues.*.options.*' => ['nullable', 'string', 'max:500'],
            'clues.*.items' => ['nullable', 'array'],
            'clues.*.items.*' => ['nullable', 'string', 'max:500'],
            'clues.*.remove_image' => ['nullable', 'boolean'],
            'clues.*.image' => ['nullable', 'image', 'max:4096'],
            'solutions' => ['required', 'array', 'min:1'],
            'solutions.*.uuid' => ['nullable', 'string'],
            'solutions.*.title' => ['nullable', 'string', 'max:255'],
            'solutions.*.content' => ['required', 'string', 'max:15000'],
            'solutions.*.remove_image' => ['nullable', 'boolean'],
            'solutions.*.image' => ['nullable', 'image', 'max:4096'],
        ], [
            'challenge_title.required' => 'Informe o título do desafio criado pelo grupo.',
            'challenge.content.required' => 'Preencha o conteúdo do Cartão de Desafio.',
            'clues.required' => 'Adicione pelo menos 1 Cartão de Pista.',
            'clues.min' => 'Adicione pelo menos 1 Cartão de Pista.',
            'clues.*.content.required' => 'Todos os Cartões de Pista precisam de conteúdo.',
            'solutions.required' => 'Adicione pelo menos 1 Carta de Solução.',
            'solutions.min' => 'Adicione pelo menos 1 Carta de Solução.',
            'solutions.*.content.required' => 'Todas as Cartas de Solução precisam de conteúdo.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function persistGroupCards(Request $request, ClassroomGroup $group, array $validated): void
    {
        DB::transaction(function () use ($request, $group, $validated): void {
            $group->update([
                'challenge_title' => trim($validated['challenge_title']),
                'status' => $group->isPublished() ? ClassroomGroup::STATUS_PUBLISHED : ClassroomGroup::STATUS_DRAFTING,
            ]);

            $existingCards = $group->cards()->get()->keyBy('uuid');
            $keptIds = [];

            $upsertCard = function (array $data, string $type, int $position, string $fileInputPrefix) use ($request, $group, $existingCards, &$keptIds): void {
                $uuid = $data['uuid'] ?? null;
                $existing = $uuid && $existingCards->has($uuid) ? $existingCards->get($uuid) : null;

                $imagePath = $existing?->image_path;
                if (! empty($data['remove_image']) && $imagePath) {
                    Storage::disk('local')->delete($imagePath);
                    $imagePath = null;
                }

                if ($request->hasFile("{$fileInputPrefix}.image")) {
                    if ($imagePath) {
                        Storage::disk('local')->delete($imagePath);
                    }
                    $imagePath = $request->file("{$fileInputPrefix}.image")
                        ->store("mission-cards/{$group->uuid}", 'local');
                }

                $rawMode = $data['card_mode'] ?? MissionCard::MODE_TEXT;
                $cardMode = match ($type) {
                    MissionCard::TYPE_CLUE => in_array($rawMode, [MissionCard::MODE_TEXT, MissionCard::MODE_CHOICE, MissionCard::MODE_ORDERING], true)
                        ? $rawMode
                        : MissionCard::MODE_TEXT,
                    default => MissionCard::MODE_TEXT,
                };

                $extraData = null;
                if ($type === MissionCard::TYPE_CHALLENGE) {
                    $columns = collect($data['columns'] ?? [])
                        ->map(fn ($col) => [
                            'title' => trim((string) ($col['title'] ?? '')),
                            'body' => trim((string) ($col['body'] ?? '')),
                        ])
                        ->filter(fn ($col) => $col['title'] !== '' || $col['body'] !== '')
                        ->values()
                        ->all();

                    $tables = collect($data['tables'] ?? [])
                        ->map(function ($tbl) {
                            $rows = collect($tbl['rows'] ?? [])
                                ->map(fn ($row) => array_map(fn ($cell) => trim((string) $cell), is_array($row) ? $row : []))
                                ->filter(fn ($row) => count($row) > 0)
                                ->values()
                                ->all();

                            return [
                                'caption' => trim((string) ($tbl['caption'] ?? '')),
                                'rows' => $rows,
                            ];
                        })
                        ->filter(fn ($tbl) => count($tbl['rows']) > 0)
                        ->values()
                        ->all();

                    if (! empty($columns) || ! empty($tables)) {
                        $extraData = [
                            'columns' => $columns,
                            'tables' => $tables,
                        ];
                    }
                } elseif ($type === MissionCard::TYPE_CLUE) {
                    if ($cardMode === MissionCard::MODE_CHOICE) {
                        $options = collect($data['options'] ?? [])
                            ->map(fn ($opt) => trim((string) $opt))
                            ->filter(fn ($opt) => $opt !== '')
                            ->values()
                            ->all();
                        $extraData = [
                            'allow_multiple' => ! empty($data['allow_multiple']),
                            'options' => $options,
                        ];
                    } elseif ($cardMode === MissionCard::MODE_ORDERING) {
                        $items = collect($data['items'] ?? [])
                            ->map(fn ($item) => trim((string) $item))
                            ->filter(fn ($item) => $item !== '')
                            ->values()
                            ->all();
                        $extraData = [
                            'items' => $items,
                        ];
                    }
                }

                $sanitizedContent = $type === MissionCard::TYPE_CHALLENGE
                    ? RichTextSanitizer::toEssayHtml((string) $data['content'])
                    : RichTextSanitizer::toHtml((string) $data['content']);

                $payload = [
                    'type' => $type,
                    'card_mode' => $cardMode,
                    'title' => isset($data['title']) && trim((string) $data['title']) !== '' ? trim((string) $data['title']) : null,
                    'content' => $sanitizedContent,
                    'image_path' => $imagePath,
                    'extra_data' => $extraData,
                    'position' => $position,
                ];

                if ($existing) {
                    $existing->update($payload);
                    $keptIds[] = $existing->id;
                } else {
                    $created = $group->cards()->create($payload);
                    $keptIds[] = $created->id;
                }
            };

            $upsertCard($validated['challenge'], MissionCard::TYPE_CHALLENGE, 0, 'challenge');

            foreach (array_values($validated['clues']) as $idx => $clue) {
                $upsertCard($clue, MissionCard::TYPE_CLUE, $idx, "clues.{$idx}");
            }

            foreach (array_values($validated['solutions']) as $idx => $solution) {
                $upsertCard($solution, MissionCard::TYPE_SOLUTION, $idx, "solutions.{$idx}");
            }

            $toDelete = $group->cards()->whereNotIn('id', $keptIds)->get();
            foreach ($toDelete as $removedCard) {
                if ($removedCard->image_path) {
                    Storage::disk('local')->delete($removedCard->image_path);
                }
                $removedCard->delete();
            }
        });
    }

    private function resolveAuthorizedGroup(Request $request, string $joinCode): ClassroomGroup|RedirectResponse
    {
        $normalizedCode = strtoupper(trim($joinCode));
        $group = ClassroomGroup::with('classroom')->where('join_code', $normalizedCode)->first();

        if (! $group || ! $group->classroom || ! $group->classroom->isMissionMode()) {
            return redirect()->route('estudante.entrar')->withErrors([
                'code' => 'Grupo não encontrado. Verifique o código com seu professor.',
            ]);
        }

        $availability = $group->classroom->accessAvailability();
        if (! $availability['available']) {
            return redirect()->route('estudante.entrar')->withErrors([
                'code' => $availability['message'],
            ]);
        }

        if ((int) session('mission_group_id') !== (int) $group->id) {
            return redirect()->route('estudante.entrar', ['code' => $group->join_code])
                ->with('info', 'Informe seu nome para entrar no grupo.');
        }

        return $group;
    }
}
