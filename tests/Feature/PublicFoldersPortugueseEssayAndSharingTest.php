<?php

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Question;
use App\Models\QuestionFolder;
use App\Models\QuestionShare;
use App\Models\StudentAnswer;
use App\Models\StudentAttempt;
use App\Models\User;
use App\Services\RichTextSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createActiveProfessor(array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'role' => 'professor',
        'status' => 'active',
    ], $attributes));
}

function defaultOptionsPayload(): array
{
    return [
        ['letter' => 'A', 'text' => 'Alternativa A', 'feedback' => ''],
        ['letter' => 'B', 'text' => 'Alternativa B', 'feedback' => ''],
        ['letter' => 'C', 'text' => 'Alternativa C', 'feedback' => ''],
        ['letter' => 'D', 'text' => 'Alternativa D', 'feedback' => ''],
        ['letter' => 'E', 'text' => 'Alternativa E', 'feedback' => ''],
    ];
}

test('professor can pre-configure sharing when creating a question and manage sharing on edit page', function () {
    $owner = createActiveProfessor();
    $colleague = createActiveProfessor(['email' => 'colega@escola.com']);

    $response = $this->actingAs($owner)->post(route('professor.perguntas.store'), [
        'area' => 'Ciências',
        'prompt' => 'Qual é o estado físico da água a 100°C ao nível do mar?',
        'correct_option' => 'C',
        'options' => defaultOptionsPayload(),
        'pending_shares' => [
            ['email' => 'colega@escola.com', 'permission' => 'view'],
        ],
    ]);

    $response->assertRedirect(route('professor.perguntas.index'));

    $question = Question::latest('id')->first();
    expect($question)->not->toBeNull();
    expect(QuestionShare::where('question_id', $question->id)->where('email', 'colega@escola.com')->exists())->toBeTrue();

    $editPage = $this->actingAs($owner)->get(route('professor.perguntas.edit', $question));
    $editPage->assertOk()
        ->assertSee('Compartilhar (1)')
        ->assertSee('colega@escola.com');
});

test('professor can set folder visibility to public, other professors can view and clone but cannot edit', function () {
    $owner = createActiveProfessor(['name' => 'Prof. Maria Silva']);
    $other = createActiveProfessor(['name' => 'Prof. João Souza']);

    $folder = QuestionFolder::create([
        'user_id' => $owner->id,
        'name' => 'Interpretação de Texto 9º Ano',
        'description' => 'Coletânea de crônicas e contos',
        'visibility' => 'private',
    ]);

    $question = Question::create([
        'user_id' => $owner->id,
        'folder_id' => $folder->id,
        'area' => 'Língua Portuguesa',
        'answer_type' => 'multiple_choice',
        'prompt' => 'Qual a ideia central do texto?',
        'correct_option' => 'A',
    ]);

    // Outro professor não pode tornar a pasta pública
    $this->actingAs($other)
        ->patch(route('professor.pastas.visibility', $folder), ['visibility' => 'public'])
        ->assertForbidden();

    // Proprietário define como pública
    $this->actingAs($owner)
        ->patch(route('professor.pastas.visibility', $folder), ['visibility' => 'public'])
        ->assertRedirect();

    expect($folder->fresh()->visibility)->toBe('public');

    // Outro professor vê na seção "Pastas Públicas da Comunidade" com nome do autor e selo Pública
    $this->actingAs($other)
        ->get(route('professor.perguntas.index'))
        ->assertOk()
        ->assertSee('Pastas Públicas da Comunidade')
        ->assertSee('Interpretação de Texto 9º Ano')
        ->assertSee('Prof. Maria Silva')
        ->assertSee('Pública');

    // Outro professor pode visualizar a pasta pública, mas não pode editá-la
    $this->actingAs($other)
        ->get(route('professor.pastas.show', $folder))
        ->assertOk()
        ->assertSee('Clonar Pasta para Minha Conta');

    $this->actingAs($other)
        ->put(route('professor.pastas.update', $folder), ['name' => 'Nome Alterado'])
        ->assertForbidden();

    // Outro professor pode clonar a pasta pública para editar sua própria cópia
    $this->actingAs($other)
        ->post(route('professor.pastas.clone', $folder))
        ->assertRedirect();

    $clonedFolder = QuestionFolder::where('user_id', $other->id)->first();
    expect($clonedFolder)->not->toBeNull();
    expect($clonedFolder->name)->toBe('Cópia de Interpretação de Texto 9º Ano');
    expect($clonedFolder->visibility)->toBe('private');
    expect($clonedFolder->questions()->count())->toBe(1);
});

test('portuguese supports descriptors, simple choice with optional justification, and essay subtypes', function () {
    $professor = createActiveProfessor();

    // 1. Alternativas simples sem justificativa
    $this->actingAs($professor)->post(route('professor.perguntas.store'), [
        'area' => 'Língua Portuguesa',
        'portuguese_subtype' => 'simple_choice',
        'prompt' => 'Assinale a alternativa com uso correto da crase.',
        'correct_option' => 'B',
        'options' => defaultOptionsPayload(),
    ])->assertRedirect(route('professor.perguntas.index'));

    $simpleQuestion = Question::latest('id')->first();
    expect($simpleQuestion->answer_type)->toBe('multiple_choice');
    expect($simpleQuestion->require_command_highlight)->toBeFalse();
    expect($simpleQuestion->require_clue_highlight)->toBeFalse();
    expect($simpleQuestion->require_justification)->toBeFalse();

    // 2. Dissertativa
    $this->actingAs($professor)->post(route('professor.perguntas.store'), [
        'area' => 'Língua Portuguesa',
        'portuguese_subtype' => 'essay',
        'answer_type' => 'essay',
        'support_title' => 'Crônica Urbana',
        'support_text' => '<p>Texto base para análise.</p>',
        'prompt' => 'Redija uma análise crítica sobre o texto de apoio.',
        'expected_answer_explanation' => 'Esperada argumentação coesa.',
    ])->assertRedirect(route('professor.perguntas.index'));

    $essayQuestion = Question::latest('id')->first();
    expect($essayQuestion->answer_type)->toBe('essay');
    expect($essayQuestion->isEssay())->toBeTrue();
    expect($essayQuestion->correct_option)->toBeNull();
    expect($essayQuestion->options()->count())->toBe(0);
});

test('essay html sanitizer preserves headings, alignment, and formatting while stripping dangerous scripts', function () {
    $dirty = '<h1 style="text-align: center">Título</h1><h2 style="text-align: right">Subtítulo</h2><p style="text-align: justify"><strong>Negrito</strong> <em>Itálico</em> <u>Sublinhado</u> <s>Taxado</s></p><script>alert(1)</script><p onclick="evil()">Texto</p>';
    $clean = RichTextSanitizer::sanitizeEssay($dirty);

    expect($clean)->toContain('<h1 style="text-align: center">Título</h1>');
    expect($clean)->toContain('<h2 style="text-align: right">Subtítulo</h2>');
    expect($clean)->toContain('<p style="text-align: justify">');
    expect($clean)->toContain('<strong>Negrito</strong>');
    expect($clean)->toContain('<em>Itálico</em>');
    expect($clean)->toContain('<u>Sublinhado</u>');
    expect($clean)->toContain('<s>Taxado</s>');
    expect($clean)->not->toContain('<script>');
    expect($clean)->not->toContain('onclick');
});

test('student can submit formatted essay answer and teacher can manually grade it', function () {
    $professor = createActiveProfessor();

    $essayQuestion = Question::create([
        'user_id' => $professor->id,
        'area' => 'Língua Portuguesa',
        'answer_type' => 'essay',
        'support_title' => 'Texto Base',
        'support_text' => '<p>Leia com atenção.</p>',
        'prompt' => 'Produza um parágrafo dissertativo.',
    ]);

    $assessment = Assessment::create([
        'user_id' => $professor->id,
        'title' => 'Avaliação Dissertativa',
    ]);
    $assessment->questions()->attach($essayQuestion->id, ['order' => 1, 'points' => 10.0]);

    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'assessment_id' => $assessment->id,
        'name' => 'Turma 9A',
        'code' => 'LP9A01',
        'is_active' => true,
    ]);

    $attempt = StudentAttempt::create([
        'classroom_id' => $classroom->id,
        'student_name' => 'Ana Clara',
        'status' => 'in_progress',
        'access_code' => '123456',
        'started_at' => now(),
    ]);

    $essayHtml = '<h1 style="text-align: center">Minha Redação</h1><p style="text-align: justify">Texto <strong>argumentativo</strong> completo.</p>';

    $this->withSession(['current_attempt_id' => $attempt->id])
        ->postJson(route('estudante.salvar_resposta', $classroom->code), [
            'question_id' => $essayQuestion->uuid,
            'answer' => $essayHtml,
            'time_spent' => 45000,
        ])
        ->assertOk();

    $answer = StudentAnswer::where('student_attempt_id', $attempt->id)->first();
    expect($answer)->not->toBeNull();
    expect($answer->initial_answer)->toContain('<h1 style="text-align: center">Minha Redação</h1>');
    expect($answer->is_correct_initial)->toBeFalse();

    // Pontuação parcial (entre 0 e 10) -> parcialmente correta (is_correct_final = false)
    $this->actingAs($professor)
        ->post(route('professor.salas.respostas.corrigir', [$classroom, $attempt, $answer]), [
            'manual_score' => 6.5,
            'teacher_comment' => 'Boa introdução, faltou desenvolver a conclusão.',
        ])
        ->assertRedirect();

    expect($answer->fresh()->is_manually_graded)->toBeTrue();
    expect((float) $answer->fresh()->score)->toBe(6.5);
    expect($answer->fresh()->is_correct_final)->toBeFalse();

    // Pontuação máxima (10.0) -> correta (is_correct_final = true)
    $this->actingAs($professor)
        ->post(route('professor.salas.respostas.corrigir', [$classroom, $attempt, $answer]), [
            'manual_score' => 10.0,
            'teacher_comment' => 'Excelente argumentação!',
        ])
        ->assertRedirect();

    expect((float) $answer->fresh()->score)->toBe(10.0);
    expect($answer->fresh()->is_correct_final)->toBeTrue();

    // Pontuação zero (0.0) -> errada (is_correct_final = false)
    $this->actingAs($professor)
        ->post(route('professor.salas.respostas.corrigir', [$classroom, $attempt, $answer]), [
            'manual_score' => 0,
        ])
        ->assertRedirect();

    expect((float) $answer->fresh()->score)->toBe(0.0);
    expect($answer->fresh()->is_correct_final)->toBeFalse();
});
