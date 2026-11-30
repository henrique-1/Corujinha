<?php

namespace App\Http\Controllers\Professor;

use App\Events\ClassroomClosed;
use App\Events\ClassroomListUpdated;
use App\Events\MissionGroupUpdated;
use App\Events\StudentAttemptUpdated;
use App\Events\StudentDeviceAuthorized;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\ClassroomGroup;
use App\Models\MissionProposal;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\StudentAttempt;
use App\Services\BroadcastService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ClassroomController extends Controller
{
    /**
     * Lista as salas de aula do professor.
     */
    public function index(): View
    {
        $classrooms = Auth::user()->classrooms()
            ->with([
                'assessment' => fn ($query) => $query->withCount('questions'),
                'missionProposal' => fn ($query) => $query->withCount('themes'),
            ])
            ->withCount(['studentAttempts', 'groups'])
            ->latest()
            ->paginate(10);

        return view('professor.salas.index', compact('classrooms'));
    }

    /**
     * Formulário de criação de sala de aula.
     */
    public function create(): View
    {
        $assessments = Auth::user()->assessments()
            ->has('questions')
            ->withCount('questions')
            ->latest()
            ->get();
        $missionProposals = Auth::user()->missionProposals()
            ->has('themes')
            ->withCount('themes')
            ->latest()
            ->get();
        $suggestedCode = Classroom::generateUniqueCode();

        return view('professor.salas.create', compact('assessments', 'missionProposals', 'suggestedCode'));
    }

    /**
     * Salva a nova sala de aula.
     */
    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('code')) && trim($request->input('code')) !== '') {
            $request->merge(['code' => strtoupper(trim($request->input('code')))]);
        } else {
            $request->merge(['code' => Classroom::generateUniqueCode()]);
        }

        $activityType = $request->input('activity_type', Classroom::ACTIVITY_ASSESSMENT) === Classroom::ACTIVITY_MISSION
            ? Classroom::ACTIVITY_MISSION
            : Classroom::ACTIVITY_ASSESSMENT;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'activity_type' => ['nullable', 'string', 'in:assessment,mission'],
            'assessment_id' => [$activityType === Classroom::ACTIVITY_ASSESSMENT ? 'required' : 'nullable'],
            'mission_proposal_id' => [$activityType === Classroom::ACTIVITY_MISSION ? 'required' : 'nullable'],
            'groups_count' => [$activityType === Classroom::ACTIVITY_MISSION ? 'required' : 'nullable', 'integer', 'min:1', 'max:50'],
            'group_names' => ['nullable', 'array'],
            'group_names.*' => ['nullable', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:20', 'unique:classrooms,code'],
            'game_mode' => ['nullable', 'string', 'in:corujinha,corujao'],
            'collective_review_enabled' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => [
                'nullable',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    if ($request->filled('starts_at') && $request->filled('ends_at')) {
                        $start = $request->date('starts_at');
                        $end = $request->date('ends_at');
                        if ($start && $end && $end->lte($start)) {
                            $fail('A data e hora de fechamento deve ser posterior à data de abertura.');
                        }
                    }
                },
            ],
        ], [
            'name.required' => 'Informe o nome da turma ou sala.',
            'assessment_id.required' => 'Selecione uma avaliação para esta sala.',
            'mission_proposal_id.required' => 'Selecione uma proposta da Oficina de Missões.',
            'groups_count.required' => 'Informe a quantidade de grupos da sala.',
            'groups_count.min' => 'Crie pelo menos 1 grupo.',
            'groups_count.max' => 'O máximo permitido é de 50 grupos por sala.',
            'code.required' => 'O código da sala é obrigatório.',
            'code.unique' => 'Este código já está em uso em outra sala.',
        ]);

        $code = strtoupper(trim($validated['code']));

        if ($activityType === Classroom::ACTIVITY_MISSION) {
            $rawProposalId = $validated['mission_proposal_id'];
            $proposal = MissionProposal::where('user_id', Auth::id())
                ->where(function ($query) use ($rawProposalId) {
                    $idStr = (string) $rawProposalId;
                    if (ctype_digit($idStr)) {
                        $query->where('id', (int) $idStr);
                    } else {
                        $query->where('uuid', $idStr);
                    }
                })
                ->first();

            if (! $proposal) {
                return back()->withInput()->withErrors([
                    'mission_proposal_id' => 'A proposta selecionada é inválida ou não pertence à sua conta.',
                ]);
            }

            $classroom = DB::transaction(function () use ($validated, $proposal, $code, $request): Classroom {
                $classroom = Classroom::create([
                    'user_id' => Auth::id(),
                    'assessment_id' => null,
                    'activity_type' => Classroom::ACTIVITY_MISSION,
                    'mission_proposal_id' => $proposal->id,
                    'name' => $validated['name'],
                    'code' => $code,
                    'game_mode' => 'corujinha',
                    'collective_review_enabled' => false,
                    'max_review_changes' => null,
                    'is_active' => true,
                    'starts_at' => $request->filled('starts_at') ? $request->date('starts_at') : null,
                    'ends_at' => $request->filled('ends_at') ? $request->date('ends_at') : null,
                ]);

                $groupsCount = (int) $validated['groups_count'];
                $customNames = $validated['group_names'] ?? [];
                for ($i = 0; $i < $groupsCount; $i++) {
                    $groupName = isset($customNames[$i]) && trim((string) $customNames[$i]) !== ''
                        ? trim((string) $customNames[$i])
                        : 'Grupo '.($i + 1);

                    $classroom->groups()->create([
                        'name' => $groupName,
                        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
                        'status' => ClassroomGroup::STATUS_WAITING,
                    ]);
                }

                return $classroom;
            });

            BroadcastService::dispatch(new ClassroomListUpdated($classroom, 'created'));

            return redirect()->route('professor.salas.show', $classroom)
                ->with('success', "Sala da Oficina de Missões criada com {$validated['groups_count']} grupo(s)!");
        }

        $rawAssessmentId = $validated['assessment_id'];
        if (! is_string($rawAssessmentId) && ! is_int($rawAssessmentId)) {
            return back()->withInput()->withErrors([
                'assessment_id' => 'A avaliação selecionada é inválida ou não pertence à sua conta.',
            ]);
        }

        $assessment = Assessment::withCount('questions')
            ->where('user_id', Auth::id())
            ->where(function ($query) use ($rawAssessmentId) {
                $idStr = (string) $rawAssessmentId;
                if (ctype_digit($idStr)) {
                    $query->where('id', (int) $idStr);
                } else {
                    $query->where('uuid', $idStr);
                }
            })
            ->first();

        if (! $assessment) {
            return back()->withInput()->withErrors([
                'assessment_id' => 'A avaliação selecionada é inválida ou não pertence à sua conta.',
            ]);
        }

        $gameMode = $request->input('game_mode', 'corujinha') === 'corujao' ? 'corujao' : 'corujinha';
        $reviewEnabled = $gameMode === 'corujao' ? false : $request->boolean('collective_review_enabled', true);
        $maxReviewChanges = $gameMode === 'corujao'
            ? null
            : $this->resolveValidatedMaxReviewChanges($request, (int) $assessment->questions_count, $reviewEnabled);

        $classroom = Classroom::create([
            'user_id' => Auth::id(),
            'assessment_id' => $assessment->id,
            'activity_type' => Classroom::ACTIVITY_ASSESSMENT,
            'name' => $validated['name'],
            'code' => $code,
            'game_mode' => $gameMode,
            'collective_review_enabled' => $reviewEnabled,
            'max_review_changes' => $maxReviewChanges,
            'is_active' => true,
            'starts_at' => $request->filled('starts_at') ? $request->date('starts_at') : null,
            'ends_at' => $request->filled('ends_at') ? $request->date('ends_at') : null,
        ]);

        BroadcastService::dispatch(new ClassroomListUpdated($classroom, 'created'));

        return redirect()->route('professor.salas.show', $classroom)
            ->with('success', "Sala de Aula criada com sucesso! Código de acesso: {$classroom->code}");
    }

    /**
     * Painel e relatório da sala de aula com os resultados dos alunos.
     */
    public function show(Request $request, Classroom $sala): View
    {
        $this->authorizeClassroom($sala);

        if ($sala->isMissionMode()) {
            $sala->load([
                'missionProposal.themes',
                'groups.theme',
                'groups.members',
                'groups.cards',
                'groups.submissions.members',
            ]);

            return view('professor.salas.show-mission', [
                'classroom' => $sala,
            ]);
        }

        $sala->load([
            'assessment' => fn ($query) => $query->withCount('questions'),
        ]);

        $search = trim((string) $request->input('search', ''));
        $sort = strtolower(trim((string) $request->input('sort', 'inicio')));
        $allowedSorts = ['inicio', 'nome', 'status', 'conclusao', 'acertos'];
        if (! in_array($sort, $allowedSorts, true)) {
            $sort = 'inicio';
        }

        $defaultDirection = ($sort === 'inicio') ? 'desc' : 'asc';
        $direction = strtolower(trim((string) $request->input('direction', $defaultDirection)));
        if (! in_array($direction, ['asc', 'desc'], true)) {
            $direction = $defaultDirection;
        }

        $query = $sala->studentAttempts();

        if ($search !== '') {
            $query->where('student_name', 'like', "%{$search}%");
        }

        match ($sort) {
            'nome' => $query->orderBy('student_name', $direction)->orderBy('id', 'desc'),
            'status' => $query->orderBy('status', $direction)->orderBy('id', 'desc'),
            'conclusao' => $query->orderByRaw("COALESCE(reviewed_at, completed_at) {$direction}")->orderBy('id', 'desc'),
            'acertos' => $query->orderBy('score', $direction)->orderBy('id', 'desc'),
            default => $query->orderBy('started_at', $direction)->orderBy('id', $direction),
        };

        $attempts = $query->paginate(20)->withQueryString();

        $totalQuestions = (int) ($sala->assessment->questions_count ?? 0);

        return view('professor.salas.show', [
            'classroom' => $sala,
            'attempts' => $attempts,
            'totalQuestions' => $totalQuestions,
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
        ]);
    }

    /**
     * Visualização da avaliação pelo professor no mesmo formato do player do estudante.
     */
    public function previewAssessment(Classroom $sala): View
    {
        $this->authorizeClassroom($sala);

        $sala->load([
            'assessment.questions.options',
        ]);

        $questions = $sala->assessment?->questions ?? collect();

        $questionsData = $questions->map(function (Question $q, $idx) {
            return array_merge($q->toPlayerPayload(), [
                'index' => $idx + 1,
                'points' => (float) ($q->pivot->points ?? 1.0),
                'saved' => null,
            ]);
        })->values()->all();

        return view('estudante.player', [
            'classroom' => $sala,
            'attempt' => null,
            'isTeacherPreview' => true,
            'questionsData' => $questionsData,
        ]);
    }

    /**
     * Formulário de edição das configurações da sala de aula.
     */
    public function edit(Classroom $sala): View
    {
        $this->authorizeClassroom($sala);
        $sala->load([
            'assessment' => fn ($query) => $query->withCount('questions'),
            'missionProposal.themes',
            'groups',
        ]);

        $missionProposals = Auth::user()->missionProposals()
            ->has('themes')
            ->withCount('themes')
            ->latest()
            ->get();

        return view('professor.salas.edit', [
            'classroom' => $sala,
            'totalQuestions' => (int) ($sala->assessment->questions_count ?? 0),
            'missionProposals' => $missionProposals,
        ]);
    }

    /**
     * Atualiza nome, revisão coletiva, grupos e agendamento da sala de aula.
     */
    public function update(Request $request, Classroom $sala): RedirectResponse
    {
        $this->authorizeClassroom($sala);
        $sala->load([
            'assessment' => fn ($query) => $query->withCount('questions'),
            'groups',
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mission_proposal_id' => [$sala->isMissionMode() ? 'required' : 'nullable'],
            'groups' => ['nullable', 'array'],
            'groups.*.uuid' => ['nullable', 'string'],
            'groups.*.name' => ['required_with:groups', 'string', 'max:100'],
            'new_groups_count' => ['nullable', 'integer', 'min:0', 'max:30'],
            'game_mode' => ['nullable', 'string', 'in:corujinha,corujao'],
            'collective_review_enabled' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => [
                'nullable',
                'date',
                function (string $attribute, mixed $value, \Closure $fail) use ($request) {
                    if ($request->filled('starts_at') && $request->filled('ends_at')) {
                        $start = $request->date('starts_at');
                        $end = $request->date('ends_at');
                        if ($start && $end && $end->lte($start)) {
                            $fail('A data e hora de fechamento deve ser posterior à data de abertura.');
                        }
                    }
                },
            ],
        ], [
            'name.required' => 'Informe o nome da turma ou sala.',
            'mission_proposal_id.required' => 'Selecione uma proposta da Oficina de Missões.',
        ]);

        if ($sala->isMissionMode()) {
            $rawProposalId = $validated['mission_proposal_id'];
            $proposal = MissionProposal::where('user_id', Auth::id())
                ->where(function ($query) use ($rawProposalId) {
                    $idStr = (string) $rawProposalId;
                    if (ctype_digit($idStr)) {
                        $query->where('id', (int) $idStr);
                    } else {
                        $query->where('uuid', $idStr);
                    }
                })
                ->first();

            if (! $proposal) {
                return back()->withInput()->withErrors([
                    'mission_proposal_id' => 'A proposta selecionada é inválida ou não pertence à sua conta.',
                ]);
            }

            DB::transaction(function () use ($sala, $validated, $proposal, $request): void {
                $sala->update([
                    'name' => $validated['name'],
                    'mission_proposal_id' => $proposal->id,
                    'starts_at' => $request->filled('starts_at') ? $request->date('starts_at') : null,
                    'ends_at' => $request->filled('ends_at') ? $request->date('ends_at') : null,
                ]);

                $existingGroups = $sala->groups->keyBy('uuid');
                $keptIds = [];

                foreach ($validated['groups'] ?? [] as $groupData) {
                    $groupUuid = $groupData['uuid'] ?? null;
                    $groupName = trim((string) ($groupData['name'] ?? ''));
                    if ($groupName === '') {
                        continue;
                    }

                    if ($groupUuid && $existingGroups->has($groupUuid)) {
                        $group = $existingGroups->get($groupUuid);
                        $group->update(['name' => $groupName]);
                        $keptIds[] = $group->id;
                    } else {
                        $created = $sala->groups()->create([
                            'name' => $groupName,
                            'join_code' => ClassroomGroup::generateUniqueJoinCode(),
                            'status' => ClassroomGroup::STATUS_WAITING,
                        ]);
                        $keptIds[] = $created->id;
                    }
                }

                // Remove grupos excluídos na edição (apenas se não houver missão publicada, ou se removidos explicitamente)
                if ($request->has('groups')) {
                    $sala->groups()->whereNotIn('id', $keptIds)->delete();
                }

                $newGroupsCount = (int) ($validated['new_groups_count'] ?? 0);
                $currentCount = $sala->groups()->count();
                for ($i = 1; $i <= $newGroupsCount; $i++) {
                    $sala->groups()->create([
                        'name' => 'Grupo '.($currentCount + $i),
                        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
                        'status' => ClassroomGroup::STATUS_WAITING,
                    ]);
                }
            });

            BroadcastService::dispatch(new ClassroomListUpdated($sala, 'updated'));

            return redirect()->route('professor.salas.show', $sala)
                ->with('success', 'Configurações e grupos da sala atualizados com sucesso!');
        }

        $gameMode = $request->input('game_mode', $sala->game_mode ?? 'corujinha') === 'corujao' ? 'corujao' : 'corujinha';
        $reviewEnabled = $gameMode === 'corujao' ? false : $request->boolean('collective_review_enabled');
        $questionCount = (int) ($sala->assessment->questions_count ?? 0);
        $maxReviewChanges = $gameMode === 'corujao'
            ? null
            : $this->resolveValidatedMaxReviewChanges($request, $questionCount, $reviewEnabled);

        $sala->update([
            'name' => $validated['name'],
            'game_mode' => $gameMode,
            'collective_review_enabled' => $reviewEnabled,
            'max_review_changes' => $maxReviewChanges,
            'starts_at' => $request->filled('starts_at') ? $request->date('starts_at') : null,
            'ends_at' => $request->filled('ends_at') ? $request->date('ends_at') : null,
        ]);

        BroadcastService::dispatch(new ClassroomListUpdated($sala, 'updated'));

        return redirect()->route('professor.salas.show', $sala)
            ->with('success', 'Configurações da sala atualizadas com sucesso!');
    }

    /**
     * Reseta a missão criada por um grupo para que ele possa escolher outro tema e recomeçar do zero.
     */
    public function resetGroup(Classroom $sala, ClassroomGroup $grupo): RedirectResponse
    {
        $this->authorizeClassroom($sala);

        if ((int) $grupo->classroom_id !== (int) $sala->id) {
            abort(404);
        }

        DB::transaction(function () use ($grupo): void {
            foreach ($grupo->cards as $card) {
                if ($card->image_path) {
                    Storage::disk('local')->delete($card->image_path);
                }
            }

            $grupo->cards()->delete();
            $grupo->submissions()->delete();
            $grupo->update([
                'mission_theme_id' => null,
                'challenge_title' => null,
                'status' => ClassroomGroup::STATUS_WAITING,
                'play_code' => null,
                'published_at' => null,
            ]);
        });

        BroadcastService::dispatch(new MissionGroupUpdated($grupo, 'group_reset'));

        return back()->with('success', "O {$grupo->name} foi resetado. Os alunos já podem escolher outro tema e recomeçar do zero.");
    }

    /**
     * Fecha definitivamente a sala de aula para novas respostas (irreversível).
     */
    public function toggleStatus(Classroom $sala): RedirectResponse
    {
        $this->authorizeClassroom($sala);

        if (! $sala->is_active) {
            return back()->with('error', 'Esta sala já foi fechada e não pode mais ser reaberta.');
        }

        $this->closeClassroomAndNotify($sala);

        return back()->with('success', 'A sala foi fechada definitivamente para novas respostas.');
    }

    /**
     * Fecha a sala (se aberta) e direciona o professor para a tela de Devolutiva.
     */
    public function enterDevolutiva(Classroom $sala): RedirectResponse
    {
        $this->authorizeClassroom($sala);

        if ($sala->is_active) {
            $this->closeClassroomAndNotify($sala);
        }

        return redirect()->route('professor.salas.devolutiva', $sala);
    }

    /**
     * Tela de Devolutiva Pedagógica da Sala com gabarito, marcações, comentários e acertos/erros nominais.
     */
    public function devolutiva(Classroom $sala): View
    {
        $this->authorizeClassroom($sala);

        if ($sala->is_active) {
            $this->closeClassroomAndNotify($sala);
        }

        $sala->load([
            'assessment.questions.options',
            'studentAttempts.answers',
        ]);

        $questions = $sala->assessment->questions;
        $attempts = $sala->studentAttempts->sortBy('student_name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $questionReports = $questions->map(function ($question) use ($attempts) {
            $correctStudents = [];
            $wrongStudents = [];
            $unansweredStudents = [];
            $optionCounts = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'E' => 0];

            foreach ($attempts as $attempt) {
                /** @var StudentAnswer|null $ans */
                $ans = $attempt->answers->firstWhere('question_id', $question->id);

                if (! $ans || (! $ans->initial_answer && ! $ans->reviewed_answer)) {
                    $unansweredStudents[] = $attempt->student_name;

                    continue;
                }

                $initial = $ans->initial_answer ? trim(strtoupper($ans->initial_answer)) : null;
                $reviewed = $ans->reviewed_answer ? trim(strtoupper($ans->reviewed_answer)) : null;
                $final = $reviewed ?: $initial;
                $changed = ($reviewed !== null && $initial !== null && $reviewed !== $initial);

                if ($final && array_key_exists($final, $optionCounts)) {
                    $optionCounts[$final]++;
                }

                $isCorrect = ($attempt->status === 'reviewed' || $reviewed !== null)
                    ? (bool) $ans->is_correct_final
                    : (bool) $ans->is_correct_initial;

                $entry = [
                    'name' => $attempt->student_name,
                    'initial' => $initial,
                    'final' => $final,
                    'changed' => $changed,
                ];

                if ($isCorrect) {
                    $correctStudents[] = $entry;
                } else {
                    $wrongStudents[] = $entry;
                }
            }

            $totalAttempts = $attempts->count();
            $correctCount = count($correctStudents);
            $accuracyRate = $totalAttempts > 0 ? round(($correctCount / $totalAttempts) * 100) : 0;

            return [
                'question' => $question,
                'expectedMarkers' => $question->expectedHighlightMarkers(),
                'correctCount' => $correctCount,
                'wrongCount' => count($wrongStudents),
                'unansweredCount' => count($unansweredStudents),
                'totalAttempts' => $totalAttempts,
                'accuracyRate' => $accuracyRate,
                'correctStudents' => $correctStudents,
                'wrongStudents' => $wrongStudents,
                'unansweredStudents' => $unansweredStudents,
                'optionCounts' => $optionCounts,
            ];
        });

        return view('professor.salas.devolutiva', [
            'classroom' => $sala,
            'attempts' => $attempts,
            'questionReports' => $questionReports,
        ]);
    }

    /**
     * Exibe o histórico detalhado da tentativa de um estudante (resposta inicial vs. revisão).
     */
    public function showAttempt(Classroom $sala, StudentAttempt $tentativa): View
    {
        $this->authorizeClassroom($sala);

        if ($tentativa->classroom_id !== $sala->id) {
            abort(404);
        }

        $tentativa->load([
            'classroom.assessment.questions.options',
            'answers.question.options',
        ]);

        $questions = $sala->assessment->questions;
        $answers = $tentativa->answers->keyBy('question_id');

        return view('professor.salas.tentativa-detalhes', [
            'classroom' => $sala,
            'attempt' => $tentativa,
            'questions' => $questions,
            'answers' => $answers,
        ]);
    }

    /**
     * Autoriza uma tentativa em dispositivo compartilhado que estava aguardando liberação.
     */
    public function authorizeAttempt(Classroom $sala, StudentAttempt $tentativa): RedirectResponse
    {
        $this->authorizeClassroom($sala);

        if ((int) $tentativa->classroom_id !== (int) $sala->id) {
            abort(404);
        }

        $tentativa->authorizeDevice();

        BroadcastService::dispatch(new StudentAttemptUpdated($tentativa));
        BroadcastService::dispatch(new StudentDeviceAuthorized($tentativa));

        return back()->with('success', "Acesso do estudante {$tentativa->student_name} autorizado com sucesso!");
    }

    /**
     * Exclui a resposta / tentativa de um estudante na sala de aula.
     */
    public function destroyAttempt(Request $request, Classroom $sala, StudentAttempt $tentativa): RedirectResponse
    {
        $this->authorizeClassroom($sala);

        if ((int) $tentativa->classroom_id !== (int) $sala->id) {
            abort(404);
        }

        $studentName = $tentativa->student_name;
        $tentativa->delete();

        if ($request->headers->get('referer') && str_contains($request->headers->get('referer'), '/tentativas/')) {
            return redirect()->route('professor.salas.show', $sala)
                ->with('success', "Resposta do estudante {$studentName} excluída com sucesso.");
        }

        return back()->with('success', "Resposta do estudante {$studentName} excluída com sucesso.");
    }

    /**
     * Realiza a correção manual de uma resposta do estudante pelo professor.
     */
    public function gradeAnswer(
        Request $request,
        Classroom $sala,
        StudentAttempt $tentativa,
        StudentAnswer $resposta
    ): RedirectResponse {
        $this->authorizeClassroom($sala);

        if ((int) $tentativa->classroom_id !== (int) $sala->id || (int) $resposta->student_attempt_id !== (int) $tentativa->id) {
            abort(404);
        }

        $assessmentQuestion = $sala->assessment?->questions()
            ->where('questions.id', $resposta->question_id)
            ->first();
        $maxPoints = (float) ($assessmentQuestion?->pivot?->points ?? 1.0);

        $validated = $request->validate([
            'manual_score' => ['required', 'numeric', 'min:0', "max:{$maxPoints}"],
            'teacher_comment' => ['nullable', 'string', 'max:2000'],
        ], [
            'manual_score.required' => 'Informe a pontuação da questão.',
            'manual_score.min' => 'A pontuação não pode ser negativa.',
            'manual_score.max' => "A pontuação máxima para esta questão é {$maxPoints}.",
        ]);

        $score = round(min($maxPoints, max(0.0, (float) $validated['manual_score'])), 2);
        $isCorrect = $score >= ($maxPoints - 0.0001);

        $resposta->update([
            'is_manually_graded' => true,
            'manual_score' => $score,
            'score' => $score,
            'is_correct_final' => $isCorrect,
            'teacher_comment' => $validated['teacher_comment'] ?? null,
        ]);

        $tentativa->recalculateScore();

        return back()->with('success', 'Correção da questão salva com sucesso!');
    }

    /**
     * Exclui uma sala.
     */
    public function destroy(Classroom $sala): RedirectResponse
    {
        $this->authorizeClassroom($sala);
        BroadcastService::dispatch(new ClassroomListUpdated($sala, 'deleted'));
        $sala->delete();

        return redirect()->route('professor.salas.index')
            ->with('success', 'Sala de aula excluída com sucesso.');
    }

    private function authorizeClassroom(Classroom $classroom): void
    {
        if ($classroom->user_id !== Auth::id() && ! Auth::user()->isSuperAdmin()) {
            abort(403);
        }
    }

    private function closeClassroomAndNotify(Classroom $sala): void
    {
        if ($sala->close()) {
            BroadcastService::dispatch(new ClassroomClosed($sala));
            BroadcastService::dispatch(new ClassroomListUpdated($sala, 'updated'));
        }
    }

    private function resolveValidatedMaxReviewChanges(Request $request, int $questionCount, bool $reviewEnabled): ?int
    {
        if (! $reviewEnabled) {
            return null;
        }

        if (! $request->filled('max_review_changes')) {
            return $questionCount > 0 ? $questionCount : null;
        }

        $rules = ['required', 'integer', 'min:1'];
        if ($questionCount > 0) {
            $rules[] = "max:{$questionCount}";
        }

        $validated = $request->validate([
            'max_review_changes' => $rules,
        ], [
            'max_review_changes.integer' => 'A quantidade de questões na revisão deve ser um número inteiro.',
            'max_review_changes.min' => 'A quantidade mínima de questões que podem ser alteradas na revisão é 1.',
            'max_review_changes.max' => "A quantidade máxima não pode exceder as {$questionCount} questões desta avaliação.",
        ]);

        return (int) $validated['max_review_changes'];
    }
}
