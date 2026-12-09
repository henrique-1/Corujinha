<?php

namespace App\Services\Programming;

use App\Models\Question;

class AutomataGraderService
{
    public const SUPPORTED_TYPES = ['dfa', 'nfa', 'pda', 'tm'];

    public function __construct(
        private readonly SandboxRunnerClient $runner,
        private readonly RandomInputGeneratorService $inputGenerator
    ) {}

    /**
     * Testa apenas a resposta (autômato ou expressão) do estudante em cadeias informadas.
     *
     * @param  array<int, string>  $testStrings
     * @return array<string, mixed>
     */
    public function testStudentOnly(Question $question, string $studentAnswerRaw, array $testStrings = []): array
    {
        $config = is_array($question->programming_config) ? $question->programming_config : [];
        $direction = (string) ($config['automata_direction'] ?? 'expression_to_automaton');
        $automataType = (string) ($config['automata_type'] ?? 'dfa');

        $strings = [];
        foreach ($testStrings as $raw) {
            foreach ($this->expandCaseStrings((string) $raw) as $item) {
                $strings[] = $item;
            }
        }
        if ($strings === []) {
            foreach ((array) ($config['test_cases'] ?? []) as $case) {
                if (is_array($case) && (bool) ($case['is_public'] ?? false)) {
                    foreach ($this->expandCaseStrings((string) ($case['input'] ?? '')) as $item) {
                        $strings[] = $item;
                    }
                }
            }
        }

        if ($strings === []) {
            $strings = [''];
        }

        return $this->runner->evaluateAutomata([
            'mode' => 'test_only',
            'direction' => $direction,
            'automata_type' => $automataType,
            'alphabet' => array_values((array) ($config['alphabet'] ?? [])),
            'student_submission' => $this->decodeSubmission($direction, $studentAnswerRaw),
            'test_strings' => $strings,
        ]);
    }

    /**
     * Corrige a resposta de Linguagens Formais e Autômatos comparando com o gabarito do professor
     * em cadeias fixas, cadeias aleatórias do alfabeto e verificação de equivalência formal (quando aplicável).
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
        $direction = (string) ($config['automata_direction'] ?? 'expression_to_automaton');
        $automataType = (string) ($config['automata_type'] ?? 'dfa');
        $alphabet = array_values((array) ($config['alphabet'] ?? []));

        if ($studentAnswerRaw === null || trim($studentAnswerRaw) === '') {
            return [
                'is_correct' => false,
                'score' => 0.0,
                'passed_count' => 0,
                'total_count' => 0,
                'execution_result' => [
                    'status' => 'empty',
                    'error' => 'Nenhuma resposta de autômato ou expressão foi enviada.',
                    'cases' => [],
                ],
            ];
        }

        $fixedCases = [];
        foreach ((array) ($config['test_cases'] ?? []) as $case) {
            if (! is_array($case)) {
                continue;
            }
            foreach ($this->expandCaseStrings((string) ($case['input'] ?? '')) as $word) {
                $fixedCases[] = [
                    'input' => $word,
                    'expected_accept' => isset($case['expected_accept']) ? (bool) $case['expected_accept'] : null,
                    'expected_tape' => isset($case['expected_tape']) ? (string) $case['expected_tape'] : null,
                    'is_public' => (bool) ($case['is_public'] ?? false),
                ];
            }
        }

        $randomCount = max(0, min(30, (int) ($config['random_cases_count'] ?? 8)));
        $randomStrings = $randomCount > 0 && $alphabet !== []
            ? $this->inputGenerator->generateAutomataStrings($alphabet, $randomCount, 0, 8)
            : [];

        $teacherSubmission = $direction === 'automaton_to_expression'
            ? (string) ($config['teacher_expression'] ?? '')
            : ($config['teacher_automaton'] ?? null);

        $response = $this->runner->evaluateAutomata([
            'mode' => 'grade',
            'direction' => $direction,
            'automata_type' => $automataType,
            'alphabet' => $alphabet,
            'teacher_submission' => $teacherSubmission,
            'student_submission' => $this->decodeSubmission($direction, $studentAnswerRaw),
            'fixed_cases' => $fixedCases,
            'random_strings' => $randomStrings,
            'check_formal_equivalence' => (bool) ($config['check_formal_equivalence'] ?? true),
        ]);

        if (! empty($response['error'])) {
            return [
                'is_correct' => false,
                'score' => 0.0,
                'passed_count' => 0,
                'total_count' => count($fixedCases) + count($randomStrings),
                'execution_result' => [
                    'status' => 'syntax_error',
                    'error' => (string) $response['error'],
                    'cases' => [],
                ],
            ];
        }

        $passedCount = (int) ($response['passed_count'] ?? 0);
        $totalCount = (int) ($response['total_count'] ?? 0);
        $isEquivalent = (bool) ($response['is_equivalent'] ?? ($totalCount > 0 && $passedCount === $totalCount));
        $isCorrect = $isEquivalent && ($totalCount === 0 || $passedCount === $totalCount);

        $score = $totalCount > 0
            ? round($maxPoints * ($passedCount / $totalCount), 2)
            : ($isCorrect ? $maxPoints : 0.0);

        return [
            'is_correct' => $isCorrect,
            'score' => $score,
            'passed_count' => $passedCount,
            'total_count' => $totalCount,
            'execution_result' => [
                'status' => $isCorrect ? 'accepted' : 'wrong_answer',
                'is_equivalent' => $isEquivalent,
                'counterexample' => $response['counterexample'] ?? null,
                'passed_count' => $passedCount,
                'total_count' => $totalCount,
                'cases' => (array) ($response['cases'] ?? []),
            ],
        ];
    }

    private function decodeSubmission(string $direction, string $raw): mixed
    {
        if ($direction === 'automaton_to_expression') {
            return trim($raw);
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : $raw;
    }

    /**
     * Expande múltiplas cadeias informadas em um único caso (separadas por quebra de linha ou vírgula).
     *
     * @return array<int, string>
     */
    private function expandCaseStrings(string $rawInput): array
    {
        $trimmed = trim($rawInput);
        if ($trimmed === '') {
            return [''];
        }

        $parts = preg_split('/[\r\n,]+/', $trimmed) ?: [$trimmed];
        $result = [];
        foreach ($parts as $part) {
            $item = trim($part);
            if ($item === '' || $item === 'ε' || $item === '""') {
                $result[] = '';
            } else {
                $result[] = $item;
            }
        }

        return $result !== [] ? $result : [''];
    }
}
