<?php

use App\Events\MissionSubmissionSynced;
use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\ClassroomGroup;
use App\Models\MissionCard;
use App\Models\MissionProposal;
use App\Models\MissionSubmission;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\StudentAttempt;
use App\Models\User;
use App\Services\Reports\ClassroomReportDataService;
use App\Services\Reports\ExcelReportGenerator;
use App\Services\Reports\PdfReportGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function makeProfessor(): User
{
    return User::factory()->create([
        'role' => 'professor',
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
}

function makePublishedMissionRoom(): array
{
    $professor = makeProfessor();
    $proposal = MissionProposal::create([
        'user_id' => $professor->id,
        'title' => 'Oficina de Mistérios',
    ]);
    $theme = $proposal->themes()->create([
        'title' => 'Mistério na Biblioteca',
        'description' => 'Desvende o enigma',
        'position' => 0,
    ]);
    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'activity_type' => Classroom::ACTIVITY_MISSION,
        'mission_proposal_id' => $proposal->id,
        'name' => 'Turma Oficina',
        'code' => Classroom::generateUniqueCode(),
        'is_active' => true,
    ]);
    $group = $classroom->groups()->create([
        'name' => 'Grupo Alfa',
        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
        'play_code' => ClassroomGroup::generateUniquePlayCode(),
        'mission_theme_id' => $theme->id,
        'challenge_title' => 'O Livro Perdido',
        'status' => ClassroomGroup::STATUS_PUBLISHED,
        'published_at' => now(),
    ]);
    $group->members()->create([
        'student_name' => 'Lucas Criador',
        'joined_at' => now(),
    ]);
    $group->cards()->create([
        'type' => MissionCard::TYPE_CHALLENGE,
        'card_mode' => MissionCard::MODE_TEXT,
        'title' => 'O Desafio',
        'content' => '<p>Quem pegou o livro?</p>',
        'position' => 0,
    ]);
    $clue = $group->cards()->create([
        'type' => MissionCard::TYPE_CLUE,
        'card_mode' => MissionCard::MODE_CHOICE,
        'title' => 'Pista 1',
        'content' => '<p>Onde estava a chave?</p>',
        'extra_data' => ['allow_multiple' => false, 'options' => ['Na gaveta', 'No balcão']],
        'position' => 0,
    ]);
    $group->cards()->create([
        'type' => MissionCard::TYPE_SOLUTION,
        'card_mode' => MissionCard::MODE_TEXT,
        'title' => 'Solução',
        'content' => '<p>Estava no balcão.</p>',
        'position' => 0,
    ]);

    return [$professor, $classroom, $group, $clue];
}

test('students solving a published mission collaborate in real time via Reverb events', function () {
    Event::fake([MissionSubmissionSynced::class]);

    [, , $group, $clue] = makePublishedMissionRoom();

    // Aluno 1 entra na missão
    $this->post(route('estudante.iniciar'), [
        'code' => $group->play_code,
        'student_name' => 'Beatriz',
    ])->assertRedirect(route('estudante.jogar.play', $group->play_code));

    Event::assertDispatched(MissionSubmissionSynced::class, fn ($e) => $e->action === 'player_joined' && $e->actorName === 'Beatriz');

    // Aluno 1 salva rascunho colaborativo
    $this->patchJson(route('estudante.jogar.rascunho', $group->play_code), [
        'answer_text' => 'Achamos que foi no balcão',
        'used_clues' => [$clue->uuid],
        'clue_responses' => [$clue->uuid => ['No balcão']],
    ], ['X-Mission-Client-Id' => 'client-1'])
        ->assertOk()
        ->assertJson(['ok' => true]);

    Event::assertDispatched(MissionSubmissionSynced::class, fn ($e) => $e->action === 'state_updated' && $e->clientId === 'client-1');

    // Foco e cursor
    $this->postJson(route('estudante.jogar.foco', $group->play_code), [
        'target_key' => 'answer',
        'active' => true,
    ], ['X-Mission-Client-Id' => 'client-1'])->assertOk();

    $this->postJson(route('estudante.jogar.cursor', $group->play_code), [
        'x_pct' => 42.5,
        'y_pct' => 30.2,
        'field_hint' => 'Conclusão',
    ], ['X-Mission-Client-Id' => 'client-1'])->assertOk();

    Event::assertDispatched(MissionSubmissionSynced::class, fn ($e) => $e->action === 'editing_focus');
    Event::assertDispatched(MissionSubmissionSynced::class, fn ($e) => $e->action === 'editing_cursor');

    // Envio final dispara submission_completed
    $this->post(route('estudante.jogar.submit', $group->play_code), [
        'answer_text' => 'Resposta final da equipe: estava no balcão.',
        'used_clues' => [$clue->uuid],
        'clue_responses' => [$clue->uuid => ['No balcão']],
    ])->assertRedirect(route('estudante.jogar.result', $group->play_code));

    Event::assertDispatched(MissionSubmissionSynced::class, fn ($e) => $e->action === 'submission_completed');

    $submission = $group->submissions()->first();
    expect($submission->status)->toBe(MissionSubmission::STATUS_SUBMITTED)
        ->and($submission->clue_responses)->toBe([$clue->uuid => ['No balcão']]);
});

test('oficina das missoes classroom report exports pdf, xlsx and zip with all groups and answers', function () {
    [$professor, $classroom, $group, $clue] = makePublishedMissionRoom();

    // Segundo grupo sem publicação para garantir que todos os grupos apareçam
    $classroom->groups()->create([
        'name' => 'Grupo Beta',
        'join_code' => ClassroomGroup::generateUniqueJoinCode(),
        'status' => ClassroomGroup::STATUS_WAITING,
    ]);

    $submission = $group->submissions()->create([
        'status' => MissionSubmission::STATUS_SUBMITTED,
        'answer_text' => 'Foi no balcão pela pista da chave.',
        'used_clues' => [$clue->uuid],
        'clue_responses' => [$clue->uuid => ['No balcão']],
        'completed_at' => now(),
    ]);
    $submission->members()->create(['student_name' => 'Mariana', 'joined_at' => now()]);
    $submission->members()->create(['student_name' => 'Pedro', 'joined_at' => now()]);

    $this->actingAs($professor);

    $this->get(route('professor.salas.relatorio.download', ['sala' => $classroom, 'type' => 'pdf']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->get(route('professor.salas.relatorio.download', ['sala' => $classroom, 'type' => 'xlsx']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $this->get(route('professor.salas.relatorio.download', ['sala' => $classroom, 'type' => 'zip']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/zip');

    $data = app(ClassroomReportDataService::class)->getData($classroom);
    expect($data['is_mission_mode'])->toBeTrue()
        ->and($data['total_groups'])->toBe(2)
        ->and($data['groups'][0]['name'])->toBe('Grupo Alfa')
        ->and($data['groups'][0]['submissions'][0]['students_label'])->toContain('Mariana', 'Pedro')
        ->and($data['groups'][1]['name'])->toBe('Grupo Beta');
});

test('classroom report handles all 5 question types including manual grading and formatted answers', function () {
    $professor = makeProfessor();

    $qSimple = Question::create([
        'user_id' => $professor->id,
        'area' => 'História',
        'answer_type' => 'multiple_choice',
        'require_command_highlight' => false,
        'require_clue_highlight' => false,
        'prompt' => 'Questão simples',
        'correct_option' => 'A',
    ]);
    $qDescriptors = Question::create([
        'user_id' => $professor->id,
        'area' => 'Língua Portuguesa',
        'answer_type' => 'multiple_choice',
        'require_command_highlight' => true,
        'require_clue_highlight' => true,
        'expected_commands' => 'Identifique',
        'prompt' => 'Questão de descritores',
        'correct_option' => 'B',
    ]);
    $qMath = Question::create([
        'user_id' => $professor->id,
        'area' => 'Matemática',
        'answer_type' => 'direct_input',
        'expected_answer' => '42',
        'prompt' => 'Quanto é 6 x 7?',
    ]);
    $qEssay = Question::create([
        'user_id' => $professor->id,
        'area' => 'Biologia',
        'answer_type' => 'essay',
        'prompt' => 'Explique a fotossíntese.',
    ]);
    $qSyntactic = Question::create([
        'user_id' => $professor->id,
        'area' => 'Língua Portuguesa',
        'answer_type' => 'syntactic_analysis',
        'prompt' => 'Analise a frase.',
        'syntactic_config' => ['mode' => 'free', 'allowed_categories' => ['Sujeito'], 'sentences' => []],
    ]);

    $assessment = Assessment::create([
        'user_id' => $professor->id,
        'title' => 'Simulado Completo',
    ]);
    $assessment->questions()->attach([
        $qSimple->id => ['points' => 1],
        $qDescriptors->id => ['points' => 1],
        $qMath->id => ['points' => 1],
        $qEssay->id => ['points' => 1],
        $qSyntactic->id => ['points' => 1],
    ]);

    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'assessment_id' => $assessment->id,
        'name' => 'Turma Mista',
        'code' => Classroom::generateUniqueCode(),
        'is_active' => false,
    ]);

    $attempt = StudentAttempt::create([
        'classroom_id' => $classroom->id,
        'student_name' => 'Carlos',
        'access_code' => 'ALU-1234',
        'status' => 'completed',
        'started_at' => now(),
        'completed_at' => now(),
    ]);

    StudentAnswer::create([
        'student_attempt_id' => $attempt->id,
        'question_id' => $qSimple->id,
        'initial_answer' => 'A',
        'is_correct_initial' => true,
        'time_spent_seconds' => 10,
    ]);
    StudentAnswer::create([
        'student_attempt_id' => $attempt->id,
        'question_id' => $qDescriptors->id,
        'initial_answer' => 'B',
        'is_correct_initial' => true,
        'time_spent_seconds' => 15,
    ]);
    StudentAnswer::create([
        'student_attempt_id' => $attempt->id,
        'question_id' => $qMath->id,
        'initial_answer' => '42',
        'is_correct_initial' => true,
        'time_spent_seconds' => 20,
    ]);
    StudentAnswer::create([
        'student_attempt_id' => $attempt->id,
        'question_id' => $qEssay->id,
        'initial_answer' => '<p>A planta converte luz em energia.</p>',
        'is_correct_initial' => false,
        'is_manually_graded' => true,
        'is_correct_final' => true,
        'manual_score' => 1.0,
        'score' => 1.0,
        'time_spent_seconds' => 60,
    ]);
    StudentAnswer::create([
        'student_attempt_id' => $attempt->id,
        'question_id' => $qSyntactic->id,
        'initial_answer' => json_encode([['annotations' => [['category' => 'Sujeito', 'text' => 'A planta']]]]),
        'is_correct_initial' => true,
        'score' => 1.0,
        'time_spent_seconds' => 30,
    ]);

    $data = app(ClassroomReportDataService::class)->getData($classroom);
    $student = $data['students'][0];

    expect($student['correct_count'])->toBe(5)
        ->and($student['accuracy_percentage'])->toBe(100.0)
        ->and($student['answers_per_question'][$qEssay->id]['answer'])->toBe('A planta converte luz em energia. [Nota: 1,00]')
        ->and($student['answers_per_question'][$qSyntactic->id]['answer'])->toContain('Sujeito: A planta')
        ->and($data['question_stats'][$qSimple->id]['question_type_label'])->toBe('Alternativa Simples')
        ->and($data['question_stats'][$qDescriptors->id]['question_type_label'])->toBe('Descritores')
        ->and($data['question_stats'][$qMath->id]['question_type_label'])->toBe('Matemática (Resposta Direta)')
        ->and($data['question_stats'][$qEssay->id]['question_type_label'])->toBe('Dissertativa')
        ->and($data['question_stats'][$qSyntactic->id]['question_type_label'])->toBe('Análise Sintática');

    $pdfBinary = app(PdfReportGenerator::class)->generateClassroomPdf($data);
    $xlsxBinary = app(ExcelReportGenerator::class)->generateClassroomXlsx($data);
    expect(strlen($pdfBinary))->toBeGreaterThan(500)
        ->and(strlen($xlsxBinary))->toBeGreaterThan(500);
});

test('professor can create essay question for any non-math subject while math keeps direct_input', function () {
    $professor = makeProfessor();
    $this->actingAs($professor);

    $this->post(route('professor.perguntas.store'), [
        'area' => 'História',
        'answer_type' => 'essay',
        'prompt' => 'Discorra sobre a Independência do Brasil.',
        'expected_answer_explanation' => 'Citar fatores políticos e econômicos de 1822.',
        'time_limit_seconds' => 300,
    ])->assertRedirect(route('professor.perguntas.index'));

    $question = Question::where('area', 'História')->first();
    expect($question)->not->toBeNull()
        ->and($question->answer_type)->toBe('essay')
        ->and($question->isEssay())->toBeTrue();

    // Em Matemática, direct_input continua funcionando normalmente
    $this->post(route('professor.perguntas.store'), [
        'area' => 'Matemática',
        'answer_type' => 'direct_input',
        'prompt' => 'Resolva 2x = 10.',
        'expected_answer' => '5',
        'time_limit_seconds' => 180,
    ])->assertRedirect(route('professor.perguntas.index'));

    $mathQuestion = Question::where('area', 'Matemática')->first();
    expect($mathQuestion)->not->toBeNull()
        ->and($mathQuestion->answer_type)->toBe('direct_input');
});
