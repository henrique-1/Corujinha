<?php

namespace App\Http\Controllers\Professor;

use App\Events\QuestionUpdated;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\GradeLevel;
use App\Models\Question;
use App\Models\QuestionFolder;
use App\Models\QuestionOption;
use App\Models\StudentAttempt;
use App\Models\TeachingArea;
use App\Services\BroadcastService;
use App\Services\Programming\AutomataGraderService;
use App\Services\Programming\RandomInputGeneratorService;
use App\Services\Programming\SandboxRunnerClient;
use App\Services\RichTextSanitizer;
use App\Support\SyntacticAnalysisTaxonomy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuestionController extends Controller
{
    /**
     * Lista as perguntas cadastradas pelo professor com filtros por turma/área.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $tab = $request->input('tab', 'minhas');

        if ($tab === 'compartilhadas') {
            $query = Question::with(['options', 'folder', 'user', 'shares.user'])
                ->where('user_id', '!=', $user->id)
                ->whereHas('shares', function ($q) use ($user) {
                    $q->where('user_id', $user->id)
                        ->orWhere('email', mb_strtolower($user->email));
                });
        } else {
            $query = $user->questions()->with(['options', 'folder', 'shares.user']);
        }

        if ($request->filled('area')) {
            $query->where('area', $request->input('area'));
        }

        if ($request->filled('grade_level')) {
            $query->where('grade_level', $request->input('grade_level'));
        }

        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(function ($q) use ($term) {
                $q->where('prompt', 'like', $term)
                    ->orWhere('support_title', 'like', $term)
                    ->orWhere('focus', 'like', $term);
            });
        }

        $questions = $query->latest()
            ->paginate(10)
            ->withQueryString();

        $myQuestionsCount = $user->questions()->count();
        $sharedQuestionsCount = Question::where('user_id', '!=', $user->id)
            ->whereHas('shares', function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('email', mb_strtolower($user->email));
            })->count();

        $areas = $user->questions()->whereNotNull('area')->distinct()->pluck('area')->filter()->values();
        $gradeLevels = $user->questions()->whereNotNull('grade_level')->distinct()->pluck('grade_level')->filter()->values();

        $myFolders = $user->questionFolders()->withCount('questions')->latest()->get();
        $sharedFolders = QuestionFolder::whereHas('shares', function ($q) use ($user) {
            $q->where('user_id', $user->id)
                ->orWhere('email', mb_strtolower($user->email));
        })->withCount('questions')->with(['user', 'shares' => fn ($q) => $q->where('user_id', $user->id)->orWhere('email', mb_strtolower($user->email))])->latest()->get();
        $publicFolders = QuestionFolder::where('visibility', 'public')
            ->where('user_id', '!=', $user->id)
            ->withCount('questions')
            ->with('user')
            ->latest()
            ->get();

        return view('professor.perguntas.index', compact(
            'questions',
            'areas',
            'gradeLevels',
            'myFolders',
            'sharedFolders',
            'publicFolders',
            'tab',
            'myQuestionsCount',
            'sharedQuestionsCount'
        ));
    }

    /**
     * Formulário de criação de pergunta.
     */
    public function create(): View
    {
        $suggestedAreas = TeachingArea::orderBy('name')->pluck('name');
        $suggestedGradeLevels = GradeLevel::orderBy('id')->pluck('name');
        $folders = Auth::user()->questionFolders()->orderBy('name')->get();

        return view('professor.perguntas.create', compact('suggestedAreas', 'suggestedGradeLevels', 'folders'));
    }

    /**
     * Armazena uma nova pergunta com suas opções e devolutivas.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateQuestionData($request);

        $imagePath = null;
        if ($request->hasFile('support_image')) {
            $imagePath = $request->file('support_image')->store('questions/images', 'local');
        }

        $expectedAnswerImagePath = null;
        if ($request->hasFile('expected_answer_image')) {
            $expectedAnswerImagePath = $request->file('expected_answer_image')->store('questions/expected_answers', 'local');
        }

        $supportTitle = $validated['support_title'] ?? null;
        $supportText = RichTextSanitizer::sanitize($validated['support_text'] ?? null);
        $folderId = $this->resolveFolderId($validated['folder_id'] ?? null);
        $gradeLevel = GradeLevel::findOrCreateSimilar($validated['grade_level'] ?? null);
        $focusPayload = $this->resolveFocusPayload($request, $validated);

        $answerConfig = $this->resolveAnswerConfiguration($request, $validated);

        $syntacticConfig = $answerConfig['answer_type'] === 'syntactic_analysis'
            ? $this->normalizeSyntacticConfig($validated['syntactic_config'] ?? null)
            : null;

        $programmingConfig = in_array($answerConfig['answer_type'], ['block_programming', 'code_programming', 'formal_automata'], true)
            ? $this->normalizeProgrammingConfig($answerConfig['answer_type'], $validated['programming_config'] ?? null)
            : null;

        $question = Question::create([
            'user_id' => Auth::id(),
            'folder_id' => $folderId,
            'focus' => $focusPayload['focus'],
            'focus_terms' => $focusPayload['focus_terms'],
            'area' => $validated['area'] ?? null,
            'answer_type' => $answerConfig['answer_type'],
            'syntactic_config' => $syntacticConfig,
            'programming_config' => $programmingConfig,
            'expected_answer' => $answerConfig['answer_type'] === 'direct_input' ? ($validated['expected_answer'] ?? null) : null,
            'expected_answer_explanation' => $validated['expected_answer_explanation'] ?? null,
            'expected_answer_image_path' => $expectedAnswerImagePath,
            'grade_level' => $gradeLevel,
            'time_limit_seconds' => (int) ($validated['time_limit_seconds'] ?? 180),
            'support_type' => $this->resolveSupportType($supportTitle, $supportText, $imagePath),
            'support_title' => $supportTitle,
            'support_text' => $supportText,
            'support_image_path' => $imagePath,
            'prompt' => $validated['prompt'],
            'require_command_highlight' => $answerConfig['require_command_highlight'],
            'require_clue_highlight' => $answerConfig['require_clue_highlight'],
            'require_justification' => $answerConfig['require_justification'],
            'expected_commands' => $answerConfig['is_portuguese_descriptors'] ? ($validated['expected_commands'] ?? null) : null,
            'command_feedback' => $answerConfig['is_portuguese_descriptors'] ? ($validated['command_feedback'] ?? null) : null,
            'expected_clues' => $answerConfig['is_portuguese_descriptors'] ? ($validated['expected_clues'] ?? null) : null,
            'clue_feedback' => $answerConfig['is_portuguese_descriptors'] ? ($validated['clue_feedback'] ?? null) : null,
            'correct_option' => $answerConfig['answer_type'] === 'multiple_choice' ? ($validated['correct_option'] ?? null) : null,
        ]);

        if ($answerConfig['answer_type'] === 'multiple_choice' && ! empty($validated['options'])) {
            foreach ($validated['options'] as $opt) {
                QuestionOption::create([
                    'question_id' => $question->id,
                    'letter' => $opt['letter'],
                    'text' => $opt['text'],
                    'feedback' => $opt['feedback'] ?? null,
                ]);
            }
        }

        if (! empty($validated['pending_shares'])) {
            foreach ($validated['pending_shares'] as $pendingShare) {
                QuestionShareController::grantShareAccess(
                    $question,
                    $pendingShare['email'],
                    $pendingShare['permission'],
                    Auth::user()
                );
            }
        }

        return redirect()->route('professor.perguntas.index')
            ->with('success', 'Pergunta cadastrada com sucesso!');
    }

    /**
     * Formulário de edição de pergunta.
     */
    public function edit(Question $pergunta): View
    {
        $this->authorizeQuestion($pergunta);
        $pergunta->load(['options', 'shares.user']);

        $suggestedAreas = TeachingArea::orderBy('name')->pluck('name');
        $suggestedGradeLevels = GradeLevel::orderBy('id')->pluck('name');
        $folders = Auth::user()->questionFolders()->orderBy('name')->get();

        return view('professor.perguntas.edit', [
            'question' => $pergunta,
            'suggestedAreas' => $suggestedAreas,
            'suggestedGradeLevels' => $suggestedGradeLevels,
            'folders' => $folders,
        ]);
    }

    /**
     * Atualiza a pergunta.
     */
    public function update(Request $request, Question $pergunta): RedirectResponse
    {
        $this->authorizeQuestion($pergunta);

        $validated = $this->validateQuestionData($request);

        $imagePath = $pergunta->support_image_path;
        if ($request->boolean('remove_support_image') && $imagePath) {
            $this->deleteSupportImageFile($imagePath);
            $imagePath = null;
        }

        if ($request->hasFile('support_image')) {
            if ($imagePath) {
                $this->deleteSupportImageFile($imagePath);
            }
            $imagePath = $request->file('support_image')->store('questions/images', 'local');
        }

        $expectedAnswerImagePath = $pergunta->expected_answer_image_path;
        if ($request->boolean('remove_expected_answer_image') && $expectedAnswerImagePath) {
            $this->deleteSupportImageFile($expectedAnswerImagePath);
            $expectedAnswerImagePath = null;
        }

        if ($request->hasFile('expected_answer_image')) {
            if ($expectedAnswerImagePath) {
                $this->deleteSupportImageFile($expectedAnswerImagePath);
            }
            $expectedAnswerImagePath = $request->file('expected_answer_image')->store('questions/expected_answers', 'local');
        }

        $supportTitle = $validated['support_title'] ?? null;
        $supportText = RichTextSanitizer::sanitize($validated['support_text'] ?? null);
        $folderId = array_key_exists('folder_id', $validated)
            ? $this->resolveFolderId($validated['folder_id'])
            : $pergunta->folder_id;
        $gradeLevel = GradeLevel::findOrCreateSimilar($validated['grade_level'] ?? null);
        $focusPayload = $this->resolveFocusPayload($request, $validated);

        $answerConfig = $this->resolveAnswerConfiguration($request, $validated);

        $syntacticConfig = $answerConfig['answer_type'] === 'syntactic_analysis'
            ? $this->normalizeSyntacticConfig($validated['syntactic_config'] ?? null)
            : null;

        $programmingConfig = in_array($answerConfig['answer_type'], ['block_programming', 'code_programming', 'formal_automata'], true)
            ? $this->normalizeProgrammingConfig($answerConfig['answer_type'], $validated['programming_config'] ?? null)
            : null;

        $pergunta->update([
            'folder_id' => $folderId,
            'focus' => $focusPayload['focus'],
            'focus_terms' => $focusPayload['focus_terms'],
            'area' => $validated['area'] ?? null,
            'answer_type' => $answerConfig['answer_type'],
            'syntactic_config' => $syntacticConfig,
            'programming_config' => $programmingConfig,
            'expected_answer' => $answerConfig['answer_type'] === 'direct_input' ? ($validated['expected_answer'] ?? null) : null,
            'expected_answer_explanation' => $validated['expected_answer_explanation'] ?? null,
            'expected_answer_image_path' => $expectedAnswerImagePath,
            'grade_level' => $gradeLevel,
            'time_limit_seconds' => (int) ($validated['time_limit_seconds'] ?? 180),
            'support_type' => $this->resolveSupportType($supportTitle, $supportText, $imagePath),
            'support_title' => $supportTitle,
            'support_text' => $supportText,
            'support_image_path' => $imagePath,
            'prompt' => $validated['prompt'],
            'require_command_highlight' => $answerConfig['require_command_highlight'],
            'require_clue_highlight' => $answerConfig['require_clue_highlight'],
            'require_justification' => $answerConfig['require_justification'],
            'expected_commands' => $answerConfig['is_portuguese_descriptors'] ? ($validated['expected_commands'] ?? null) : null,
            'command_feedback' => $answerConfig['is_portuguese_descriptors'] ? ($validated['command_feedback'] ?? null) : null,
            'expected_clues' => $answerConfig['is_portuguese_descriptors'] ? ($validated['expected_clues'] ?? null) : null,
            'clue_feedback' => $answerConfig['is_portuguese_descriptors'] ? ($validated['clue_feedback'] ?? null) : null,
            'correct_option' => $answerConfig['answer_type'] === 'multiple_choice' ? ($validated['correct_option'] ?? null) : null,
        ]);

        if ($answerConfig['answer_type'] !== 'multiple_choice') {
            $pergunta->options()->delete();
        } elseif (! empty($validated['options'])) {
            foreach ($validated['options'] as $opt) {
                QuestionOption::updateOrCreate(
                    ['question_id' => $pergunta->id, 'letter' => $opt['letter']],
                    ['text' => $opt['text'], 'feedback' => $opt['feedback'] ?? null]
                );
            }
        }

        $broadcastKeys = Classroom::where('is_active', true)
            ->whereHas('assessment.questions', fn ($q) => $q->where('questions.id', $pergunta->id))
            ->pluck('broadcast_key')
            ->filter()
            ->values()
            ->all();

        if (! empty($broadcastKeys)) {
            $pergunta->load('options');
            BroadcastService::dispatch(new QuestionUpdated($pergunta, $broadcastKeys));
        }

        return redirect()->route('professor.perguntas.index')
            ->with('success', 'Pergunta atualizada com sucesso!');
    }

    /**
     * Serve a imagem de apoio da pergunta apenas para o professor proprietário,
     * super_admin ou estudante com tentativa ativa em sala cuja avaliação inclui a pergunta.
     */
    public function showSupportImage(Question $question): StreamedResponse
    {
        if (! $this->canViewSupportImage($question) || ! $question->hasImageSupport()) {
            abort(404);
        }

        $path = $question->support_image_path;
        $disk = null;

        if (Storage::disk('local')->exists($path)) {
            $disk = 'local';
        } elseif (Storage::disk('public')->exists($path)) {
            $disk = 'public';
        }

        if (! $disk) {
            abort(404);
        }

        return Storage::disk($disk)->response(
            $path,
            null,
            [
                'Cache-Control' => 'private, max-age=3600',
            ]
        );
    }

    /**
     * Serve a imagem da resolução esperada da pergunta.
     */
    public function showExpectedAnswerImage(Question $question): StreamedResponse
    {
        if (! $this->canViewExpectedAnswerImage($question) || ! $question->hasExpectedAnswerImage()) {
            abort(404);
        }

        $path = $question->expected_answer_image_path;
        $disk = null;

        if (Storage::disk('local')->exists($path)) {
            $disk = 'local';
        } elseif (Storage::disk('public')->exists($path)) {
            $disk = 'public';
        }

        if (! $disk) {
            abort(404);
        }

        return Storage::disk($disk)->response(
            $path,
            null,
            [
                'Cache-Control' => 'private, max-age=3600',
            ]
        );
    }

    /**
     * Exclui uma pergunta.
     */
    public function destroy(Question $pergunta): RedirectResponse
    {
        $this->authorizeQuestion($pergunta);

        if ($pergunta->support_image_path) {
            $this->deleteSupportImageFile($pergunta->support_image_path);
        }

        if ($pergunta->expected_answer_image_path) {
            $this->deleteSupportImageFile($pergunta->expected_answer_image_path);
        }

        $pergunta->delete();

        return redirect()->route('professor.perguntas.index')
            ->with('success', 'Pergunta excluída com sucesso.');
    }

    private function canViewSupportImage(Question $question): bool
    {
        $user = Auth::user();
        if ($user && $user->isActive() && $question->canView($user)) {
            return true;
        }

        $attemptId = session('current_attempt_id');
        if (! $attemptId) {
            return false;
        }

        $attempt = StudentAttempt::with('classroom.assessment.questions')->find($attemptId);
        if (! $attempt || ! $attempt->classroom || ! $attempt->classroom->assessment) {
            return false;
        }

        return $attempt->classroom->assessment->questions->contains('id', $question->id);
    }

    private function canViewExpectedAnswerImage(Question $question): bool
    {
        $user = Auth::user();
        if ($user && $user->isActive() && $question->canView($user)) {
            return true;
        }

        $attemptId = session('current_attempt_id');
        if (! $attemptId) {
            return false;
        }

        $attempt = StudentAttempt::with('classroom.assessment.questions')->find($attemptId);
        if (! $attempt || ! $attempt->classroom || ! $attempt->classroom->assessment) {
            return false;
        }

        if (! in_array($attempt->status, ['submitted', 'reviewed', 'completed'], true) && $attempt->classroom->is_active) {
            return false;
        }

        return $attempt->classroom->assessment->questions->contains('id', $question->id);
    }

    private function deleteSupportImageFile(string $imagePath): void
    {
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($imagePath)) {
                Storage::disk($disk)->delete($imagePath);
            }
        }
    }

    private function authorizeQuestion(Question $question): void
    {
        if ($question->user_id !== Auth::id() && ! Auth::user()->isSuperAdmin()) {
            abort(403, 'Acesso não autorizado a esta pergunta.');
        }
    }

    /**
     * Valida os dados de entrada de criação e edição de pergunta.
     *
     * @return array<string, mixed>
     */
    private function validateQuestionData(Request $request): array
    {
        $area = mb_strtolower(trim((string) $request->input('area', '')));
        $isMath = str_contains($area, 'matemát') || str_contains($area, 'matemat');
        $isPortuguese = $area !== '' && (str_contains($area, 'portugu') || str_contains($area, 'língua portuguesa'));
        $answerType = $request->input('answer_type', 'multiple_choice');
        $portugueseSubtype = $request->input('portuguese_subtype', 'descriptors');

        $rules = [
            'focus' => ['nullable', 'string', 'max:1000'],
            'focus_terms' => ['nullable', 'array'],
            'focus_terms.*' => ['string', 'max:255'],
            'folder_id' => ['nullable'],
            'area' => ['nullable', 'string', 'max:100'],
            'answer_type' => ['nullable', 'in:multiple_choice,direct_input,essay,syntactic_analysis,block_programming,code_programming,formal_automata'],
            'portuguese_subtype' => ['nullable', 'in:descriptors,simple_choice,essay,syntactic_analysis'],
            'syntactic_config' => ['nullable'],
            'programming_config' => ['nullable'],
            'grade_level' => ['nullable', 'string', 'max:100'],
            'time_limit_seconds' => ['nullable', 'integer', 'min:30', 'max:3600'],
            'support_title' => ['nullable', 'string', 'max:255'],
            'support_text' => ['nullable', 'string'],
            'support_image' => ['nullable', 'image', 'max:5120'],
            'remove_support_image' => ['nullable', 'boolean'],
            'prompt' => ['required', 'string'],
            'expected_answer' => ['nullable', 'string'],
            'expected_answer_explanation' => ['nullable', 'string'],
            'expected_answer_image' => ['nullable', 'image', 'max:5120'],
            'remove_expected_answer_image' => ['nullable', 'boolean'],
            'require_command_highlight' => ['nullable', 'boolean'],
            'require_clue_highlight' => ['nullable', 'boolean'],
            'require_justification' => ['nullable', 'boolean'],
            'expected_commands' => ['nullable', 'string'],
            'command_feedback' => ['nullable', 'string'],
            'expected_clues' => ['nullable', 'string'],
            'clue_feedback' => ['nullable', 'string'],
            'pending_shares' => ['nullable', 'array'],
            'pending_shares.*.email' => ['required', 'email', 'max:255'],
            'pending_shares.*.permission' => ['required', 'in:view,edit'],
        ];

        $isEssay = (! $isMath && $answerType === 'essay') || ($isPortuguese && $portugueseSubtype === 'essay');
        $isSyntacticAnalysis = $isPortuguese && ($answerType === 'syntactic_analysis' || $portugueseSubtype === 'syntactic_analysis');
        $isProgramming = in_array($answerType, ['block_programming', 'code_programming', 'formal_automata'], true);

        if ($isMath && $answerType === 'direct_input') {
            $rules['expected_answer'] = ['required', 'string', 'max:2000'];
            $rules['correct_option'] = ['nullable'];
            $rules['options'] = ['nullable', 'array'];
        } elseif ($isEssay || $isSyntacticAnalysis || $isProgramming) {
            $rules['correct_option'] = ['nullable'];
            $rules['options'] = ['nullable', 'array'];
        } else {
            $rules['correct_option'] = ['required', 'in:A,B,C,D,E'];
            $rules['options'] = ['required', 'array', 'size:5'];
            $rules['options.*.letter'] = ['required', 'in:A,B,C,D,E'];
            $rules['options.*.text'] = ['required', 'string'];
            $rules['options.*.feedback'] = ['nullable', 'string'];
        }

        $validated = $request->validate($rules, [
            'prompt.required' => 'Informe o comando / enunciado da pergunta.',
            'expected_answer.required' => 'Cadastre a resposta esperada para esta pergunta de matemática.',
            'expected_answer_image.image' => 'A foto da resolução esperada deve ser uma imagem válida (JPG, PNG, WEBP).',
            'expected_answer_image.max' => 'A foto da resolução esperada deve ter no máximo 5 MB.',
            'support_image.image' => 'O arquivo de apoio deve ser uma imagem válida (JPG, PNG, WEBP).',
            'support_image.max' => 'A imagem de apoio deve ter no máximo 5 MB.',
            'time_limit_seconds.min' => 'O tempo mínimo por questão é de 30 segundos.',
            'time_limit_seconds.max' => 'O tempo máximo por questão é de 3600 segundos (60 minutos).',
            'correct_option.required' => 'Selecione qual alternativa é o gabarito correto.',
            'options.*.text.required' => 'Preencha o texto de todas as 5 alternativas (A até E).',
        ]);

        if ($isSyntacticAnalysis) {
            $normalized = $this->normalizeSyntacticConfig($request->input('syntactic_config'));
            if (empty($normalized['sentences'])) {
                throw ValidationException::withMessages([
                    'syntactic_config' => 'Cadastre pelo menos 1 frase com ao menos 1 marcação sintática.',
                ]);
            }
            $validated['syntactic_config'] = $normalized;
        }

        if ($isProgramming) {
            $validated['programming_config'] = $this->normalizeProgrammingConfig(
                $answerType,
                $request->input('programming_config')
            );
        }

        return $validated;
    }

    /**
     * Resolve o tipo de resposta e exigências pedagógicas conforme área e subcategoria.
     *
     * @param  array<string, mixed>  $validated
     * @return array{answer_type: string, require_command_highlight: bool, require_clue_highlight: bool, require_justification: bool, is_portuguese_descriptors: bool}
     */
    private function resolveAnswerConfiguration(Request $request, array $validated): array
    {
        $area = mb_strtolower(trim((string) ($validated['area'] ?? '')));
        $isMath = str_contains($area, 'matemát') || str_contains($area, 'matemat');
        $isPortuguese = $area !== '' && (str_contains($area, 'portugu') || str_contains($area, 'língua portuguesa'));

        if ($isMath && ($validated['answer_type'] ?? '') === 'direct_input') {
            return [
                'answer_type' => 'direct_input',
                'require_command_highlight' => false,
                'require_clue_highlight' => false,
                'require_justification' => false,
                'is_portuguese_descriptors' => false,
            ];
        }

        if ($isPortuguese) {
            $subtype = $validated['portuguese_subtype'] ?? null;
            if ($subtype === 'syntactic_analysis' || ($validated['answer_type'] ?? '') === 'syntactic_analysis') {
                return [
                    'answer_type' => 'syntactic_analysis',
                    'require_command_highlight' => false,
                    'require_clue_highlight' => false,
                    'require_justification' => false,
                    'is_portuguese_descriptors' => false,
                ];
            }

            if ($subtype === 'essay' || ($validated['answer_type'] ?? '') === 'essay') {
                return [
                    'answer_type' => 'essay',
                    'require_command_highlight' => false,
                    'require_clue_highlight' => false,
                    'require_justification' => false,
                    'is_portuguese_descriptors' => false,
                ];
            }

            if ($subtype === 'simple_choice') {
                return [
                    'answer_type' => 'multiple_choice',
                    'require_command_highlight' => false,
                    'require_clue_highlight' => false,
                    'require_justification' => $request->boolean('require_justification', false),
                    'is_portuguese_descriptors' => false,
                ];
            }

            return [
                'answer_type' => 'multiple_choice',
                'require_command_highlight' => $request->boolean('require_command_highlight', true),
                'require_clue_highlight' => $request->boolean('require_clue_highlight', true),
                'require_justification' => true,
                'is_portuguese_descriptors' => true,
            ];
        }

        if (in_array($validated['answer_type'] ?? '', ['block_programming', 'code_programming', 'formal_automata'], true)) {
            return [
                'answer_type' => (string) $validated['answer_type'],
                'require_command_highlight' => false,
                'require_clue_highlight' => false,
                'require_justification' => false,
                'is_portuguese_descriptors' => false,
            ];
        }

        if (! $isMath && ($validated['answer_type'] ?? '') === 'essay') {
            return [
                'answer_type' => 'essay',
                'require_command_highlight' => false,
                'require_clue_highlight' => false,
                'require_justification' => false,
                'is_portuguese_descriptors' => false,
            ];
        }

        return [
            'answer_type' => 'multiple_choice',
            'require_command_highlight' => false,
            'require_clue_highlight' => false,
            'require_justification' => $request->boolean('require_justification', false),
            'is_portuguese_descriptors' => false,
        ];
    }

    /**
     * Normaliza e valida a estrutura JSON de análise sintática enviada pelo formulário.
     *
     * @return array{mode: string, allowed_categories: array<int, string>, sentences: array<int, array<string, mixed>>}
     */
    private function normalizeSyntacticConfig(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'syntactic_config' => 'Configuração de análise sintática inválida.',
            ]);
        }

        $mode = ($decoded['mode'] ?? 'guided') === 'free' ? 'free' : 'guided';
        $allowedCategories = array_values(array_filter(
            (array) ($decoded['allowed_categories'] ?? []),
            fn ($cat) => is_string($cat) && SyntacticAnalysisTaxonomy::isValidCategory($cat)
        ));

        $sentences = [];
        foreach ((array) ($decoded['sentences'] ?? []) as $sIdx => $sentence) {
            if (! is_array($sentence)) {
                continue;
            }
            $text = trim((string) ($sentence['text'] ?? ''));
            if ($text === '') {
                continue;
            }

            $tokens = SyntacticAnalysisTaxonomy::tokenize($text);
            if (empty($tokens)) {
                continue;
            }

            $annotations = [];
            foreach ((array) ($sentence['annotations'] ?? []) as $aIdx => $ann) {
                if (! is_array($ann)) {
                    continue;
                }
                $start = (int) ($ann['start_token'] ?? -1);
                $end = (int) ($ann['end_token'] ?? -1);
                $label = trim((string) ($ann['label'] ?? ''));
                $category = trim((string) ($ann['category'] ?? ''));

                if ($start < 0 || $end < $start || $end >= count($tokens)) {
                    throw ValidationException::withMessages([
                        'syntactic_config' => 'Um dos trechos selecionados está fora dos limites da frase.',
                    ]);
                }

                if (! SyntacticAnalysisTaxonomy::isValidLabel($label)) {
                    throw ValidationException::withMessages([
                        'syntactic_config' => 'Classificação sintática inválida na frase '.($sIdx + 1).'.',
                    ]);
                }

                $sliceText = implode(' ', array_slice($tokens, $start, $end - $start + 1));

                $annotations[] = [
                    'id' => ! empty($ann['id']) ? (string) $ann['id'] : 's'.($sIdx + 1).'_a'.($aIdx + 1),
                    'start_token' => $start,
                    'end_token' => $end,
                    'text' => $sliceText,
                    'category' => SyntacticAnalysisTaxonomy::isValidCategory($category) ? $category : '',
                    'label' => $label,
                    'feedback' => isset($ann['feedback']) && trim((string) $ann['feedback']) !== ''
                        ? trim((string) $ann['feedback'])
                        : null,
                ];
            }

            if (empty($annotations)) {
                throw ValidationException::withMessages([
                    'syntactic_config' => 'Cada frase cadastrada deve ter pelo menos 1 marcação sintática.',
                ]);
            }

            $sentences[] = [
                'id' => ! empty($sentence['id']) ? (string) $sentence['id'] : 's'.($sIdx + 1),
                'text' => $text,
                'tokens' => $tokens,
                'annotations' => $annotations,
            ];
        }

        return [
            'mode' => $mode,
            'allowed_categories' => $allowedCategories,
            'sentences' => $sentences,
        ];
    }

    private function resolveSupportType(?string $supportTitle, ?string $supportText, ?string $imagePath): string
    {
        $hasText = ! empty(trim((string) $supportTitle))
            || ! empty(trim(strip_tags((string) $supportText)));
        $hasImage = ! empty($imagePath);

        if ($hasText && $hasImage) {
            return 'mixed';
        }

        if ($hasImage) {
            return 'image';
        }

        return 'text';
    }

    private function resolveFolderId(mixed $raw): ?int
    {
        if (empty($raw)) {
            return null;
        }

        $rawStr = (string) $raw;
        $folder = QuestionFolder::where(function ($query) {
            $query->where('user_id', Auth::id())
                ->orWhereHas('shares', function ($q) {
                    $q->where('permission', 'edit')
                        ->where(function ($sq) {
                            $sq->where('user_id', Auth::id())
                                ->orWhere('email', mb_strtolower(Auth::user()->email));
                        });
                });
        })->where(function ($query) use ($rawStr) {
            if (ctype_digit($rawStr)) {
                $query->where('id', (int) $rawStr);
            } else {
                $query->where('uuid', $rawStr);
            }
        })->first();

        return $folder?->id;
    }

    /**
     * Resolve os termos de foco e a string consolidada.
     *
     * @param  array<string, mixed>  $validated
     * @return array{focus: ?string, focus_terms: ?array<int, string>}
     */
    private function resolveFocusPayload(Request $request, array $validated): array
    {
        $terms = $request->input('focus_terms');
        if (is_array($terms)) {
            $terms = array_values(array_filter(array_map('trim', $terms)));
        } else {
            $terms = [];
        }

        $singleFocus = isset($validated['focus']) ? trim((string) $validated['focus']) : null;
        if (empty($terms) && ! empty($singleFocus)) {
            $terms = [$singleFocus];
        }

        if (empty($terms)) {
            return [
                'focus' => null,
                'focus_terms' => null,
            ];
        }

        return [
            'focus' => implode(', ', $terms),
            'focus_terms' => $terms,
        ];
    }

    /**
     * Permite que o professor teste o gabarito de programação/LFA antes de salvar a questão.
     */
    public function testProgramming(Request $request): JsonResponse
    {
        $answerType = (string) $request->input('answer_type', 'code_programming');
        $config = $this->normalizeProgrammingConfig($answerType, $request->input('programming_config'));

        try {
            if ($answerType === 'formal_automata') {
                $question = new Question([
                    'answer_type' => 'formal_automata',
                    'programming_config' => $config,
                ]);

                $direction = (string) ($config['automata_direction'] ?? 'expression_to_automaton');
                $rawSub = $direction === 'automaton_to_expression'
                    ? (string) ($config['teacher_expression'] ?? '')
                    : json_encode($config['teacher_automaton'] ?? [], JSON_UNESCAPED_UNICODE);

                $result = app(AutomataGraderService::class)->testStudentOnly(
                    $question,
                    (string) $rawSub,
                    array_map(static fn (array $c): string => (string) ($c['input'] ?? ''), (array) ($config['test_cases'] ?? []))
                );

                return response()->json($result);
            }

            $language = $answerType === 'block_programming'
                ? 'python'
                : (string) ($config['language'] ?? 'portugol');
            $code = $answerType === 'block_programming'
                ? (string) ($config['teacher_generated_code'] ?? '')
                : (string) ($config['teacher_code'] ?? '');

            $inputs = [];
            $labels = [];
            foreach ((array) ($config['test_cases'] ?? []) as $idx => $c) {
                if (! is_array($c)) {
                    continue;
                }
                $baseLabel = trim((string) ($c['label'] ?? ''));
                if ($baseLabel === '') {
                    $baseLabel = 'Caso '.($idx + 1);
                }
                $caseInputs = $this->extractProgrammingCaseInputs($c);
                $inputs[] = implode("\n", $caseInputs);
                $labels[] = $baseLabel;
            }

            $randomCount = max(0, min(15, (int) ($config['random_cases_count'] ?? 0)));
            $randomSchema = (array) ($config['random_input_schema'] ?? []);
            if ($randomCount > 0 && $randomSchema !== []) {
                $randomInputs = app(RandomInputGeneratorService::class)
                    ->generateProgrammingInputs($randomSchema, $randomCount);
                foreach ($randomInputs as $idx => $randIn) {
                    $inputs[] = $randIn;
                    $labels[] = 'Entrada Aleatória '.($idx + 1);
                }
            }

            if ($inputs === []) {
                $inputs = [''];
                $labels = ['Execução padrão'];
            }

            $defaultTimeoutMs = in_array($language, ['portugol', 'java'], true) ? 8000 : 5000;
            $timeoutMs = max(500, min(20000, (int) ($config['timeout_ms'] ?? $defaultTimeoutMs)));

            $result = app(SandboxRunnerClient::class)->executeBatch(
                $language,
                $code,
                $inputs,
                $timeoutMs
            );

            if (isset($result['results']) && is_array($result['results'])) {
                foreach ($result['results'] as $idx => &$resItem) {
                    if (is_array($resItem)) {
                        $resItem['label'] = $labels[$idx] ?? 'Teste '.($idx + 1);
                        $resItem['input'] = $inputs[$idx] ?? '';
                    }
                }
                unset($resItem);
            }

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 502);
        }
    }

    /**
     * Normaliza e valida a estrutura JSON de questões de Programação e LFA.
     *
     * @return array<string, mixed>
     */
    private function normalizeProgrammingConfig(string $answerType, mixed $raw): array
    {
        $data = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($data)) {
            throw ValidationException::withMessages([
                'programming_config' => 'Configuração de programação/autômato inválida.',
            ]);
        }

        $testCases = [];
        foreach ((array) ($data['test_cases'] ?? []) as $case) {
            if (! is_array($case)) {
                continue;
            }
            $caseInputs = $this->extractProgrammingCaseInputs($case);
            $testCases[] = [
                'label' => mb_substr(trim((string) ($case['label'] ?? '')), 0, 80),
                'input' => $caseInputs[0],
                'inputs' => $caseInputs,
                'expected_output' => isset($case['expected_output']) ? (string) $case['expected_output'] : null,
                'expected_accept' => isset($case['expected_accept']) ? (bool) $case['expected_accept'] : null,
                'expected_tape' => isset($case['expected_tape']) ? (string) $case['expected_tape'] : null,
                'is_public' => (bool) ($case['is_public'] ?? false),
            ];
        }

        $base = [
            'allow_test_run' => (bool) ($data['allow_test_run'] ?? true),
            'allow_resolution_image' => (bool) ($data['allow_resolution_image'] ?? true),
            'random_cases_count' => max(0, min(30, (int) ($data['random_cases_count'] ?? 0))),
            'timeout_ms' => max(500, min(20000, (int) ($data['timeout_ms'] ?? 8000))),
            'ignore_case' => (bool) ($data['ignore_case'] ?? false),
            'test_cases' => $testCases,
        ];

        if ($answerType === 'block_programming') {
            $teacherCode = trim((string) ($data['teacher_generated_code'] ?? ''));
            if ($teacherCode === '') {
                throw ValidationException::withMessages([
                    'programming_config' => 'Monte os blocos de resposta do professor antes de salvar.',
                ]);
            }

            return array_merge($base, [
                'teacher_blocks' => $data['teacher_blocks'] ?? null,
                'teacher_generated_code' => $teacherCode,
                'starter_blocks' => $data['starter_blocks'] ?? null,
                'allowed_categories' => array_values(array_filter(array_map('strval', (array) ($data['allowed_categories'] ?? [])))),
                'random_input_schema' => array_values(array_filter((array) ($data['random_input_schema'] ?? []), 'is_array')),
            ]);
        }

        if ($answerType === 'code_programming') {
            $language = (string) ($data['language'] ?? 'portugol');
            if (! in_array($language, SandboxRunnerClient::SUPPORTED_LANGUAGES, true)) {
                throw ValidationException::withMessages([
                    'programming_config' => 'Linguagem de programação não suportada.',
                ]);
            }
            $teacherCode = trim((string) ($data['teacher_code'] ?? ''));
            if ($teacherCode === '') {
                throw ValidationException::withMessages([
                    'programming_config' => 'Informe o código gabarito do professor.',
                ]);
            }

            return array_merge($base, [
                'language' => $language,
                'teacher_code' => $teacherCode,
                'starter_code' => (string) ($data['starter_code'] ?? ''),
                'random_input_schema' => array_values(array_filter((array) ($data['random_input_schema'] ?? []), 'is_array')),
            ]);
        }

        // formal_automata
        $direction = (string) ($data['automata_direction'] ?? 'expression_to_automaton');
        if (! in_array($direction, ['expression_to_automaton', 'automaton_to_expression'], true)) {
            $direction = 'expression_to_automaton';
        }
        $automataType = (string) ($data['automata_type'] ?? 'dfa');
        if (! in_array($automataType, AutomataGraderService::SUPPORTED_TYPES, true)) {
            $automataType = 'dfa';
        }
        $alphabet = array_values(array_filter(array_map('trim', (array) ($data['alphabet'] ?? [])), static fn (string $s): bool => $s !== ''));

        return array_merge($base, [
            'automata_direction' => $direction,
            'automata_type' => $automataType,
            'alphabet' => $alphabet,
            'given_expression' => (string) ($data['given_expression'] ?? ''),
            'given_automaton' => $data['given_automaton'] ?? null,
            'teacher_expression' => (string) ($data['teacher_expression'] ?? ''),
            'teacher_automaton' => $data['teacher_automaton'] ?? null,
            'check_formal_equivalence' => (bool) ($data['check_formal_equivalence'] ?? true),
        ]);
    }

    /**
     * Extrai a lista normalizada de entradas de um caso de teste (com retrocompatibilidade para `input` único).
     *
     * @param  array<string, mixed>  $case
     * @return array<int, string>
     */
    private function extractProgrammingCaseInputs(array $case): array
    {
        if (isset($case['inputs']) && is_array($case['inputs']) && $case['inputs'] !== []) {
            return array_values(array_map(static fn (mixed $item): string => (string) $item, $case['inputs']));
        }

        return [(string) ($case['input'] ?? '')];
    }
}
