<?php

namespace App\Services\Programming;

use App\Models\Question;

class ProgrammingGraderService
{
    public function __construct(
        private readonly SandboxRunnerClient $runner,
        private readonly RandomInputGeneratorService $inputGenerator
    ) {}

    /**
     * Executa apenas o código do estudante (botão "Testar" durante a prova).
     *
     * @return array<string, mixed>
     */
    public function testStudentOnly(Question $question, string $studentAnswerRaw, ?string $customInput = null): array
    {
        $config = is_array($question->programming_config) ? $question->programming_config : [];
        $language = $this->resolveLanguage($question, $config);
        $studentCode = $this->extractSourceCode($question, $studentAnswerRaw);

        if (trim($studentCode) === '') {
            return [
                'ok' => false,
                'compilation_error' => 'Nenhum código ou bloco foi montado para execução.',
                'results' => [],
            ];
        }

        $inputs = [];
        $labels = [];

        if ($customInput !== null && $customInput !== '') {
            $inputs[] = $customInput;
            $labels[] = 'Entrada personalizada';
        } else {
            foreach ((array) ($config['test_cases'] ?? []) as $index => $case) {
                if (! is_array($case) || ! (bool) ($case['is_public'] ?? false)) {
                    continue;
                }
                $baseLabel = trim((string) ($case['label'] ?? ''));
                if ($baseLabel === '') {
                    $baseLabel = 'Exemplo '.($index + 1);
                }
                $caseInputs = $this->extractCaseInputs($case);
                $inputs[] = implode("\n", $caseInputs);
                $labels[] = $baseLabel;
            }
        }

        if ($inputs === []) {
            $inputs[] = '';
            $labels[] = 'Execução sem entrada';
        }

        $defaultTimeoutMs = in_array($language, ['portugol', 'java'], true) ? 8000 : 5000;
        $timeoutMs = max(500, min(20000, (int) ($config['timeout_ms'] ?? $defaultTimeoutMs)));
        $response = $this->runner->executeBatch($language, $studentCode, $inputs, $timeoutMs);

        $results = [];
        foreach ((array) ($response['results'] ?? []) as $idx => $res) {
            $results[] = [
                'label' => $labels[$idx] ?? 'Teste '.($idx + 1),
                'input' => $inputs[$idx] ?? '',
                'stdout' => (string) ($res['stdout'] ?? ''),
                'stderr' => (string) ($res['stderr'] ?? ''),
                'exit_code' => (int) ($res['exit_code'] ?? -1),
                'timed_out' => (bool) ($res['timed_out'] ?? false),
                'execution_time_ms' => (int) ($res['execution_time_ms'] ?? 0),
            ];
        }

        return [
            'ok' => (bool) ($response['ok'] ?? false),
            'compilation_error' => $response['compilation_error'] ?? null,
            'results' => $results,
        ];
    }

    /**
     * Corrige a submissão do estudante executando a versão do professor e a do aluno
     * nos mesmos casos de teste (fixos + entradas aleatórias) e comparando as saídas.
     *
     * @return array{
     *     is_correct: bool,
     *     score: float,
     *     passed_count: int,
     *     total_count: int,
     *     execution_result: array<string, mixed>
     * }
     */
    public function grade(Question $question, ?string $studentAnswerRaw, float $maxPoints = 1.0): array
    {
        $config = is_array($question->programming_config) ? $question->programming_config : [];
        $language = $this->resolveLanguage($question, $config);
        $teacherCode = $this->extractTeacherCode($question, $config);
        $studentCode = $this->extractSourceCode($question, (string) ($studentAnswerRaw ?? ''));

        if (trim($studentCode) === '') {
            return [
                'is_correct' => false,
                'score' => 0.0,
                'passed_count' => 0,
                'total_count' => 0,
                'execution_result' => [
                    'status' => 'empty',
                    'compilation_error' => 'Nenhuma resposta de código ou blocos enviada.',
                    'cases' => [],
                ],
            ];
        }

        $casesMeta = [];
        $inputs = [];

        foreach ((array) ($config['test_cases'] ?? []) as $index => $case) {
            if (! is_array($case)) {
                continue;
            }
            $baseLabel = trim((string) ($case['label'] ?? ''));
            if ($baseLabel === '') {
                $baseLabel = 'Caso '.($index + 1);
            }
            $caseInputs = $this->extractCaseInputs($case);
            $inputs[] = implode("\n", $caseInputs);
            $casesMeta[] = [
                'type' => 'fixed',
                'is_public' => (bool) ($case['is_public'] ?? false),
                'label' => $baseLabel,
                'fallback_expected' => isset($case['expected_output']) ? (string) $case['expected_output'] : null,
            ];
        }

        $randomCount = max(0, min(15, (int) ($config['random_cases_count'] ?? 0)));
        $randomSchema = (array) ($config['random_input_schema'] ?? []);
        if ($randomCount > 0 && $randomSchema !== []) {
            $randomInputs = $this->inputGenerator->generateProgrammingInputs($randomSchema, $randomCount);
            foreach ($randomInputs as $idx => $randInput) {
                $inputs[] = $randInput;
                $casesMeta[] = [
                    'type' => 'random',
                    'is_public' => false,
                    'label' => 'Entrada Aleatória '.($idx + 1),
                    'fallback_expected' => null,
                ];
            }
        }

        if ($inputs === []) {
            $inputs[] = '';
            $casesMeta[] = [
                'type' => 'fixed',
                'is_public' => true,
                'label' => 'Execução padrão',
                'fallback_expected' => null,
            ];
        }

        $defaultTimeoutMs = in_array($language, ['portugol', 'java'], true) ? 8000 : 5000;
        $timeoutMs = max(500, min(20000, (int) ($config['timeout_ms'] ?? $defaultTimeoutMs)));
        $ignoreCase = (bool) ($config['ignore_case'] ?? false);

        $teacherRun = trim($teacherCode) !== ''
            ? $this->runner->executeBatch($language, $teacherCode, $inputs, $timeoutMs)
            : ['ok' => true, 'compilation_error' => null, 'results' => []];

        $studentRun = $this->runner->executeBatch($language, $studentCode, $inputs, $timeoutMs);

        if (! empty($studentRun['compilation_error'])) {
            return [
                'is_correct' => false,
                'score' => 0.0,
                'passed_count' => 0,
                'total_count' => count($inputs),
                'execution_result' => [
                    'status' => 'compilation_error',
                    'compilation_error' => (string) $studentRun['compilation_error'],
                    'cases' => [],
                ],
            ];
        }

        $passedCount = 0;
        $evaluatedCases = [];
        $teacherResults = (array) ($teacherRun['results'] ?? []);
        $studentResults = (array) ($studentRun['results'] ?? []);

        foreach ($inputs as $idx => $input) {
            $meta = $casesMeta[$idx];
            $tRes = $teacherResults[$idx] ?? null;
            $sRes = $studentResults[$idx] ?? [];

            $expectedOutput = $tRes !== null
                ? (string) ($tRes['stdout'] ?? '')
                : (string) ($meta['fallback_expected'] ?? '');

            $studentOutput = (string) ($sRes['stdout'] ?? '');
            $studentTimedOut = (bool) ($sRes['timed_out'] ?? false);
            $studentExitCode = (int) ($sRes['exit_code'] ?? -1);

            $teacherSucceeded = $tRes === null || (! (bool) ($tRes['timed_out'] ?? false) && (int) ($tRes['exit_code'] ?? 0) === 0);
            $passed = $teacherSucceeded
                && ! $studentTimedOut
                && $studentExitCode === 0
                && $this->outputsMatch($expectedOutput, $studentOutput, $ignoreCase);

            if ($passed) {
                $passedCount++;
            }

            $evaluatedCases[] = [
                'label' => $meta['label'],
                'type' => $meta['type'],
                'is_public' => $meta['is_public'],
                'passed' => $passed,
                'timed_out' => $studentTimedOut,
                'exit_code' => $studentExitCode,
                'execution_time_ms' => (int) ($sRes['execution_time_ms'] ?? 0),
                'input' => $meta['is_public'] ? $input : null,
                'expected_output' => $meta['is_public'] ? $expectedOutput : null,
                'student_output' => $studentOutput,
                'stderr' => (string) ($sRes['stderr'] ?? ''),
            ];
        }

        $totalCount = count($inputs);
        $isCorrect = $totalCount > 0 && $passedCount === $totalCount;
        $score = $totalCount > 0
            ? round($maxPoints * ($passedCount / $totalCount), 2)
            : 0.0;

        return [
            'is_correct' => $isCorrect,
            'score' => $score,
            'passed_count' => $passedCount,
            'total_count' => $totalCount,
            'execution_result' => [
                'status' => $isCorrect ? 'accepted' : 'wrong_answer',
                'compilation_error' => null,
                'passed_count' => $passedCount,
                'total_count' => $totalCount,
                'cases' => $evaluatedCases,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function resolveLanguage(Question $question, array $config): string
    {
        if ($question->isBlockProgramming()) {
            return 'python';
        }

        $lang = (string) ($config['language'] ?? 'portugol');

        return in_array($lang, SandboxRunnerClient::SUPPORTED_LANGUAGES, true) ? $lang : 'portugol';
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function extractTeacherCode(Question $question, array $config): string
    {
        if ($question->isBlockProgramming()) {
            return (string) ($config['teacher_generated_code'] ?? $config['teacher_code'] ?? '');
        }

        return (string) ($config['teacher_code'] ?? '');
    }

    private function extractSourceCode(Question $question, string $rawAnswer): string
    {
        if ($question->isBlockProgramming()) {
            $decoded = json_decode($rawAnswer, true);
            if (is_array($decoded)) {
                return (string) ($decoded['generated_code'] ?? $decoded['code'] ?? '');
            }
        }

        return $rawAnswer;
    }

    private function outputsMatch(string $expected, string $actual, bool $ignoreCase): bool
    {
        $normExpected = $this->normalizeOutput($expected, $ignoreCase);
        $normActual = $this->normalizeOutput($actual, $ignoreCase);

        return $normExpected === $normActual;
    }

    private function normalizeOutput(string $text, bool $ignoreCase): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $text);
        $lines = array_map(static fn (string $line): string => rtrim($line), explode("\n", $normalized));
        $trimmed = trim(implode("\n", $lines));

        return $ignoreCase ? mb_strtolower($trimmed) : $trimmed;
    }

    /**
     * Extrai a lista normalizada de entradas de um caso de teste fixo.
     *
     * @param  array<string, mixed>  $case
     * @return array<int, string>
     */
    private function extractCaseInputs(array $case): array
    {
        if (isset($case['inputs']) && is_array($case['inputs']) && $case['inputs'] !== []) {
            return array_values(array_map(static fn (mixed $item): string => (string) $item, $case['inputs']));
        }

        return [(string) ($case['input'] ?? '')];
    }
}
