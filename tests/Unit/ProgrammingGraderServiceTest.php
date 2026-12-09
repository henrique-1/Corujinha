<?php

use App\Models\Question;
use App\Services\Programming\ProgrammingGraderService;
use App\Services\Programming\RandomInputGeneratorService;
use App\Services\Programming\SandboxRunnerClient;

it('grades teacher vs student outputs including random inputs and detects hardcoding', function () {
    $runner = Mockery::mock(SandboxRunnerClient::class);
    $inputGen = Mockery::mock(RandomInputGeneratorService::class);

    $inputGen->shouldReceive('generateProgrammingInputs')
        ->once()
        ->andReturn(['42']);

    // Chamada 1: código do professor (entradas ['2', '42'])
    $runner->shouldReceive('executeBatch')
        ->once()
        ->with('python', 'x = int(input()); print(x * 2)', ['2', '42'], 5000)
        ->andReturn([
            'ok' => true,
            'compilation_error' => null,
            'results' => [
                ['stdout' => "4\n", 'stderr' => '', 'exit_code' => 0, 'timed_out' => false, 'execution_time_ms' => 12],
                ['stdout' => "84\n", 'stderr' => '', 'exit_code' => 0, 'timed_out' => false, 'execution_time_ms' => 11],
            ],
        ]);

    // Chamada 2: código do aluno tentando burlar com print(4) fixo
    $runner->shouldReceive('executeBatch')
        ->once()
        ->with('python', 'print(4)', ['2', '42'], 5000)
        ->andReturn([
            'ok' => true,
            'compilation_error' => null,
            'results' => [
                ['stdout' => "4\n", 'stderr' => '', 'exit_code' => 0, 'timed_out' => false, 'execution_time_ms' => 10],
                ['stdout' => "4\n", 'stderr' => '', 'exit_code' => 0, 'timed_out' => false, 'execution_time_ms' => 10],
            ],
        ]);

    $question = new Question([
        'answer_type' => 'code_programming',
        'programming_config' => [
            'language' => 'python',
            'teacher_code' => 'x = int(input()); print(x * 2)',
            'test_cases' => [
                ['label' => 'Exemplo', 'input' => '2', 'is_public' => true],
            ],
            'random_cases_count' => 1,
            'random_input_schema' => [['type' => 'int', 'min' => 10, 'max' => 50]],
        ],
    ]);

    $grader = new ProgrammingGraderService($runner, $inputGen);
    $result = $grader->grade($question, 'print(4)', 10.0);

    expect($result['is_correct'])->toBeFalse()
        ->and($result['passed_count'])->toBe(1)
        ->and($result['total_count'])->toBe(2)
        ->and($result['score'])->toBe(5.0);
});

it('runs only student code on testStudentOnly without executing teacher code', function () {
    $runner = Mockery::mock(SandboxRunnerClient::class);
    $inputGen = new RandomInputGeneratorService;

    $runner->shouldReceive('executeBatch')
        ->once()
        ->with('portugol', 'programa { funcao inicio() { escreva("ok") } }', ['entrada1'], 8000)
        ->andReturn([
            'ok' => true,
            'compilation_error' => null,
            'results' => [
                ['stdout' => 'ok', 'stderr' => '', 'exit_code' => 0, 'timed_out' => false, 'execution_time_ms' => 15],
            ],
        ]);

    $question = new Question([
        'answer_type' => 'code_programming',
        'programming_config' => [
            'language' => 'portugol',
            'teacher_code' => 'SEGREDO_DO_PROFESSOR',
            'test_cases' => [],
        ],
    ]);

    $grader = new ProgrammingGraderService($runner, $inputGen);
    $res = $grader->testStudentOnly($question, 'programa { funcao inicio() { escreva("ok") } }', 'entrada1');

    expect($res['ok'])->toBeTrue()
        ->and($res['results'][0]['stdout'])->toBe('ok');
});
