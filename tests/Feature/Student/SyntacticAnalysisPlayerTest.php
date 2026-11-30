<?php

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\StudentAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setupSyntacticClassroom(string $mode = 'guided'): array
{
    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);
    $assessment = Assessment::create([
        'user_id' => $professor->id,
        'title' => 'Avaliação de Análise Sintática',
    ]);

    $question = Question::create([
        'user_id' => $professor->id,
        'area' => 'Língua Portuguesa',
        'answer_type' => 'syntactic_analysis',
        'prompt' => 'Analise sintaticamente as frases.',
        'require_command_highlight' => false,
        'require_clue_highlight' => false,
        'require_justification' => false,
        'syntactic_config' => [
            'mode' => $mode,
            'allowed_categories' => ['objetos_complementos_adjuntos', 'verbos_transitividade', 'vozes_verbais', 'oracoes_coordenadas'],
            'sentences' => [
                [
                    'id' => 's1',
                    'text' => 'A professora explicou o conteúdo.',
                    'tokens' => ['A', 'professora', 'explicou', 'o', 'conteúdo', '.'],
                    'annotations' => [
                        [
                            'id' => 'a1',
                            'start_token' => 2,
                            'end_token' => 2,
                            'text' => 'explicou',
                            'category' => 'verbos_transitividade',
                            'label' => 'vtd',
                            'feedback' => 'Verbo transitivo direto.',
                        ],
                        [
                            'id' => 'a2',
                            'start_token' => 3,
                            'end_token' => 4,
                            'text' => 'o conteúdo',
                            'category' => 'objetos_complementos_adjuntos',
                            'label' => 'objeto_direto',
                            'feedback' => 'Objeto direto.',
                        ],
                    ],
                ],
                [
                    'id' => 's2',
                    'text' => 'Os estudantes estudaram, mas encontraram dificuldades.',
                    'tokens' => ['Os', 'estudantes', 'estudaram', ',', 'mas', 'encontraram', 'dificuldades', '.'],
                    'annotations' => [
                        [
                            'id' => 'b1',
                            'start_token' => 4,
                            'end_token' => 6,
                            'text' => 'mas encontraram dificuldades',
                            'category' => 'oracoes_coordenadas',
                            'label' => 'coord_adversativa',
                            'feedback' => 'Ideia de oposição.',
                        ],
                        [
                            'id' => 'b2',
                            'start_token' => 0,
                            'end_token' => 2,
                            'text' => 'Os estudantes estudaram',
                            'category' => 'vozes_verbais',
                            'label' => 'voz_ativa',
                            'feedback' => 'Sujeito agente.',
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $assessment->questions()->attach($question->id, ['order' => 1, 'points' => 4.0]);

    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'assessment_id' => $assessment->id,
        'name' => 'Turma Sintaxe',
        'code' => 'SINT-'.rand(1000, 9999),
        'is_active' => true,
        'is_open' => true,
    ]);

    $attempt = StudentAttempt::create([
        'classroom_id' => $classroom->id,
        'student_name' => 'Aluno Teste',
        'student_email' => 'aluno@escola.com',
        'status' => 'in_progress',
        'started_at' => now(),
    ]);

    return compact('professor', 'assessment', 'question', 'classroom', 'attempt');
}

test('player payload strips expected syntactic labels and feedback', function () {
    ['question' => $question] = setupSyntacticClassroom('guided');

    $payload = $question->toPlayerPayload();

    expect($payload['answer_type'])->toBe('syntactic_analysis');
    expect($payload['options'])->toBe([]);
    expect($payload['syntactic_config']['sentences'][0]['annotations'][0])
        ->not->toHaveKey('label')
        ->not->toHaveKey('feedback');

    ['question' => $freeQuestion] = setupSyntacticClassroom('free');
    $freePayload = $freeQuestion->toPlayerPayload();
    expect($freePayload['syntactic_config']['sentences'][0])->not->toHaveKey('annotations');
});

test('student syntactic analysis submission in guided mode calculates proportional score', function () {
    ['classroom' => $classroom, 'question' => $question, 'attempt' => $attempt] = setupSyntacticClassroom('guided');

    $studentAnswer = [
        'sentences' => [
            [
                'sentence_id' => 's1',
                'annotations' => [
                    ['annotation_id' => 'a1', 'start_token' => 2, 'end_token' => 2, 'label' => 'vtd'], // hit
                    ['annotation_id' => 'a2', 'start_token' => 3, 'end_token' => 4, 'label' => 'objeto_direto'], // hit
                ],
            ],
            [
                'sentence_id' => 's2',
                'annotations' => [
                    ['annotation_id' => 'b1', 'start_token' => 4, 'end_token' => 6, 'label' => 'coord_adversativa'], // hit
                    ['annotation_id' => 'b2', 'start_token' => 0, 'end_token' => 2, 'label' => 'voz_reflexiva'], // miss
                ],
            ],
        ],
    ];

    $response = $this->withSession(['current_attempt_id' => $attempt->id])
        ->postJson(route('estudante.salvar_resposta', $classroom->code), [
            'question_id' => $question->uuid,
            'answer' => json_encode($studentAnswer),
            'time_spent' => 15000,
        ]);

    $response->assertOk()->assertJson(['success' => true]);

    $saved = StudentAnswer::where('student_attempt_id', $attempt->id)->where('question_id', $question->id)->first();
    expect($saved)->not->toBeNull();
    expect((float) $saved->score)->toBe(3.0); // 3/4 * 4.0 = 3.0
    expect($saved->is_correct_final)->toBeFalse();
});

test('student syntactic analysis submission in free mode grades overlapping spans regardless of order', function () {
    ['classroom' => $classroom, 'question' => $question, 'attempt' => $attempt, 'professor' => $professor] = setupSyntacticClassroom('free');

    $studentAnswer = [
        'sentences' => [
            [
                'sentence_id' => 's2',
                'annotations' => [
                    ['start_token' => 0, 'end_token' => 2, 'label' => 'voz_ativa'],
                    ['start_token' => 4, 'end_token' => 6, 'label' => 'coord_adversativa'],
                ],
            ],
            [
                'sentence_id' => 's1',
                'annotations' => [
                    ['start_token' => 3, 'end_token' => 4, 'label' => 'objeto_direto'],
                    ['start_token' => 2, 'end_token' => 2, 'label' => 'vtd'],
                ],
            ],
        ],
    ];

    $response = $this->withSession(['current_attempt_id' => $attempt->id])
        ->postJson(route('estudante.salvar_resposta', $classroom->code), [
            'question_id' => $question->uuid,
            'answer' => json_encode($studentAnswer),
            'time_spent' => 12000,
        ]);

    $response->assertOk()->assertJson(['success' => true]);

    $saved = StudentAnswer::where('student_attempt_id', $attempt->id)->where('question_id', $question->id)->first();
    expect((float) $saved->score)->toBe(4.0);
    expect($saved->is_correct_final)->toBeTrue();

    // Collective review page renders formatted markings (not raw JSON) and preserves score on finishReview
    $attempt->update(['status' => 'submitted', 'submitted_at' => now()]);
    $this->withSession(['current_attempt_id' => $attempt->id])
        ->get(route('estudante.revisao', $classroom->code))
        ->assertOk()
        ->assertSee('Suas marcações na Análise Sintática:')
        ->assertDontSee('Alternativa {"sentences"');

    $this->withSession(['current_attempt_id' => $attempt->id])
        ->post(route('estudante.concluir_revisao', $classroom->code), [
            'reviews' => [
                $question->uuid => [
                    'review_reflection' => 'Mantive minha análise sintática após a revisão.',
                ],
            ],
        ])
        ->assertRedirect(route('estudante.resultado', $classroom->code));

    $saved->refresh();
    expect((float) $saved->score)->toBe(4.0);
    expect($saved->is_correct_final)->toBeTrue();
    expect($saved->review_reflection)->toBe('Mantive minha análise sintática após a revisão.');

    // Result and teacher detail views render without error
    $this->withSession(['current_attempt_id' => $attempt->id])
        ->get(route('estudante.resultado', $classroom->code))
        ->assertOk()
        ->assertSee('Análise Sintática (4 de 4 acertos)')
        ->assertDontSee('Você manteve a resposta inicial');

    $this->actingAs($professor)
        ->get(route('professor.salas.tentativa', [$classroom, $attempt]))
        ->assertOk()
        ->assertSee('Análise Sintática (4 de 4 acertos)');
});
