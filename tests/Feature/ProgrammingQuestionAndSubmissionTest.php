<?php

use App\Models\Assessment;
use App\Models\Classroom;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\StudentAttempt;
use App\Models\User;
use App\Services\Programming\ProgrammingGraderService;
use App\Services\Programming\SandboxRunnerClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('allows professor to create programming and automata questions without leaking gabarito to students', function () {
    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);

    $response = $this->actingAs($professor)->post(route('professor.perguntas.store'), [
        'area' => 'Programação e Computação',
        'answer_type' => 'code_programming',
        'prompt' => 'Leia dois números inteiros e imprima a soma.',
        'time_limit_seconds' => 300,
        'programming_config' => json_encode([
            'language' => 'rust',
            'teacher_code' => 'fn main() { println!("secret_teacher"); }',
            'starter_code' => 'fn main() {}',
            'random_cases_count' => 3,
            'random_input_schema' => [['type' => 'int', 'min' => 1, 'max' => 10]],
            'test_cases' => [
                ['label' => 'Público', 'input' => '2 3', 'expected_output' => '5', 'is_public' => true],
                ['label' => 'Oculto', 'input' => '10 20', 'expected_output' => '30', 'is_public' => false],
            ],
        ]),
    ]);

    $response->assertRedirect();
    $question = Question::latest('id')->first();

    expect($question)->not->toBeNull()
        ->and($question->answer_type)->toBe('code_programming')
        ->and($question->isCodeProgramming())->toBeTrue();

    $payload = $question->toPlayerPayload();
    expect($payload['programming_config']['language'])->toBe('rust')
        ->and($payload['programming_config'])->not->toHaveKey('teacher_code')
        ->and($payload['programming_config']['public_test_cases'])->toHaveCount(1);
});

it('submits formal automata answer with complementary photo and grades via isolated runner', function () {
    Storage::fake('local');

    $mockRunner = Mockery::mock(SandboxRunnerClient::class);
    $mockRunner->shouldReceive('evaluateAutomata')
        ->once()
        ->andReturn([
            'ok' => true,
            'is_equivalent' => true,
            'counterexample' => null,
            'passed_count' => 2,
            'total_count' => 2,
            'cases' => [
                ['input' => 'abb', 'type' => 'fixed', 'is_public' => true, 'passed' => true, 'expected_accept' => true, 'student_accept' => true],
                ['input' => 'a', 'type' => 'fixed', 'is_public' => true, 'passed' => true, 'expected_accept' => false, 'student_accept' => false],
            ],
        ]);
    $this->app->instance(SandboxRunnerClient::class, $mockRunner);

    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);
    $question = Question::create([
        'user_id' => $professor->id,
        'area' => 'Programação e Computação',
        'answer_type' => 'formal_automata',
        'prompt' => 'Construa a expressão regular para cadeias terminadas em abb.',
        'programming_config' => [
            'automata_direction' => 'automaton_to_expression',
            'automata_type' => 'dfa',
            'alphabet' => ['a', 'b'],
            'teacher_expression' => '(a|b)*abb',
            'random_cases_count' => 0,
            'test_cases' => [
                ['input' => 'abb', 'expected_accept' => true, 'is_public' => true],
                ['input' => 'a', 'expected_accept' => false, 'is_public' => true],
            ],
        ],
    ]);

    $assessment = Assessment::create([
        'user_id' => $professor->id,
        'title' => 'Prova LFA',
    ]);
    $assessment->questions()->attach($question->id, ['order' => 1, 'points' => 2.0]);

    $classroom = Classroom::create([
        'user_id' => $professor->id,
        'assessment_id' => $assessment->id,
        'name' => 'Turma Computação',
        'code' => 'LFA123',
        'status' => 'active',
        'game_mode' => 'corujao',
        'require_device_authorization' => false,
    ]);

    $attempt = StudentAttempt::create([
        'classroom_id' => $classroom->id,
        'student_name' => 'Aluno Teste',
        'access_code' => 'ALU001',
        'status' => 'in_progress',
        'started_at' => now(),
        'is_device_authorized' => true,
    ]);

    $res = $this->withSession(['current_attempt_id' => $attempt->id])
        ->post(route('estudante.salvar_resposta', ['code' => $classroom->code]), [
            'question_id' => $question->uuid,
            'answer' => '(a|b)*abb',
            'resolution_image' => UploadedFile::fake()->image('diagrama.png'),
            'time_spent' => 12000,
        ]);

    $res->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('execution_status', 'completed');

    $saved = StudentAnswer::where('student_attempt_id', $attempt->id)->first();
    expect($saved)->not->toBeNull()
        ->and($saved->is_correct_initial)->toBeTrue()
        ->and($saved->score)->toBe(2.0)
        ->and($saved->resolution_image_path)->not->toBeNull();
});

test('caso de teste fixo com N entradas sequenciais compõe um único caso de execução e correção', function () {
    $capturedBatches = [];
    $mockRunner = Mockery::mock(SandboxRunnerClient::class);
    $mockRunner->shouldReceive('executeBatch')
        ->andReturnUsing(function (string $language, string $code, array $inputs) use (&$capturedBatches): array {
            $capturedBatches[] = $inputs;

            return [
                'ok' => true,
                'compilation_error' => null,
                'results' => array_map(static function (string $in): array {
                    $nums = array_map('intval', preg_split('/\s+/', trim($in)) ?: []);

                    return [
                        'stdout' => (string) array_sum($nums),
                        'stderr' => '',
                        'exit_code' => 0,
                        'timed_out' => false,
                        'execution_time_ms' => 12,
                    ];
                }, $inputs),
            ];
        });
    $this->app->instance(SandboxRunnerClient::class, $mockRunner);

    $professor = User::factory()->create(['role' => 'professor', 'status' => 'active']);

    $testResponse = $this->actingAs($professor)->postJson(route('professor.perguntas.test_programming'), [
        'answer_type' => 'code_programming',
        'programming_config' => [
            'language' => 'portugol',
            'teacher_code' => 'programa { funcao inicio() { inteiro a, b leia(a, b) escreva(a + b) } }',
            'random_cases_count' => 0,
            'test_cases' => [
                [
                    'label' => 'Caso Soma Simples',
                    'inputs' => ['3', '5'],
                    'is_public' => true,
                ],
                [
                    'label' => 'Caso Soma Maior',
                    'inputs' => ['10', '20'],
                    'is_public' => false,
                ],
            ],
        ],
    ]);

    $testResponse->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonCount(2, 'results')
        ->assertJsonPath('results.0.label', 'Caso Soma Simples')
        ->assertJsonPath('results.0.stdout', '8')
        ->assertJsonPath('results.1.label', 'Caso Soma Maior')
        ->assertJsonPath('results.1.stdout', '30');

    expect($capturedBatches[0])->toBe(["3\n5", "10\n20"]);

    $question = new Question([
        'area' => 'Programação e Computação',
        'answer_type' => 'code_programming',
        'prompt' => 'Leia dois inteiros e imprima a soma.',
        'programming_config' => [
            'language' => 'portugol',
            'teacher_code' => 'programa { funcao inicio() { inteiro a, b leia(a, b) escreva(a + b) } }',
            'random_cases_count' => 0,
            'test_cases' => [
                [
                    'label' => 'Caso Soma Simples',
                    'inputs' => ['3', '5'],
                    'is_public' => true,
                ],
                [
                    'label' => 'Caso Soma Maior',
                    'inputs' => ['10', '20'],
                    'is_public' => false,
                ],
            ],
        ],
    ]);

    $serialized = $question->toPlayerProgrammingConfig();
    expect($serialized['public_test_cases'][0]['inputs'] ?? null)->toBe(['3', '5']);

    $gradeResult = app(ProgrammingGraderService::class)
        ->grade($question, 'programa { funcao inicio() { inteiro a, b leia(a, b) escreva(a + b) } }', 2.0);

    expect($gradeResult['is_correct'])->toBeTrue()
        ->and($gradeResult['passed_count'])->toBe(2)
        ->and($gradeResult['total_count'])->toBe(2)
        ->and($gradeResult['score'])->toBe(2.0);
});
