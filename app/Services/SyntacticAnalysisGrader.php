<?php

namespace App\Services;

use App\Models\Question;
use App\Support\SyntacticAnalysisTaxonomy;

/**
 * Avalia respostas de questões do tipo Análise Sintática de Frases com pontuação proporcional.
 */
final class SyntacticAnalysisGrader
{
    /**
     * Avalia a resposta estruturada do estudante em relação ao gabarito da questão.
     *
     * @param  array<string, mixed>|null  $studentPayload
     * @return array{
     *     correct_count: int,
     *     total_expected: int,
     *     accuracy: float,
     *     score: float,
     *     is_correct: bool,
     *     sentences: array<int, array<string, mixed>>
     * }
     */
    public function grade(Question $question, ?array $studentPayload, float $questionPoints = 1.0): array
    {
        $config = is_array($question->syntactic_config) ? $question->syntactic_config : [];
        $mode = ($config['mode'] ?? 'guided') === 'free' ? 'free' : 'guided';
        $expectedSentences = is_array($config['sentences'] ?? null) ? $config['sentences'] : [];

        $studentBySentence = [];
        foreach ((array) ($studentPayload['sentences'] ?? []) as $entry) {
            if (! is_array($entry) || empty($entry['sentence_id'])) {
                continue;
            }
            $studentBySentence[(string) $entry['sentence_id']] = is_array($entry['annotations'] ?? null)
                ? $entry['annotations']
                : [];
        }

        $totalExpected = 0;
        $correctCount = 0;
        $sentenceDetails = [];

        foreach ($expectedSentences as $sentence) {
            $sentenceId = (string) ($sentence['id'] ?? '');
            $expectedAnnotations = is_array($sentence['annotations'] ?? null) ? $sentence['annotations'] : [];
            $studentAnnotations = $studentBySentence[$sentenceId] ?? [];

            $annotationResults = [];
            $usedStudentIndexes = [];

            foreach ($expectedAnnotations as $expected) {
                $totalExpected++;
                $expectedId = (string) ($expected['id'] ?? '');
                $expectedStart = (int) ($expected['start_token'] ?? 0);
                $expectedEnd = (int) ($expected['end_token'] ?? 0);
                $expectedLabel = (string) ($expected['label'] ?? '');

                $matchedStudent = null;
                $isHit = false;

                if ($mode === 'guided') {
                    foreach ($studentAnnotations as $idx => $cand) {
                        if (! is_array($cand) || in_array($idx, $usedStudentIndexes, true)) {
                            continue;
                        }
                        $candId = (string) ($cand['annotation_id'] ?? '');
                        $sameId = $expectedId !== '' && $candId === $expectedId;
                        $sameSpan = (int) ($cand['start_token'] ?? -1) === $expectedStart
                            && (int) ($cand['end_token'] ?? -1) === $expectedEnd;

                        if ($sameId || $sameSpan) {
                            $matchedStudent = $cand;
                            $usedStudentIndexes[] = $idx;
                            $isHit = ((string) ($cand['label'] ?? '')) === $expectedLabel;
                            break;
                        }
                    }
                } else {
                    foreach ($studentAnnotations as $idx => $cand) {
                        if (! is_array($cand) || in_array($idx, $usedStudentIndexes, true)) {
                            continue;
                        }
                        $sameSpan = (int) ($cand['start_token'] ?? -1) === $expectedStart
                            && (int) ($cand['end_token'] ?? -1) === $expectedEnd;
                        $sameLabel = ((string) ($cand['label'] ?? '')) === $expectedLabel;

                        if ($sameSpan && $sameLabel) {
                            $matchedStudent = $cand;
                            $usedStudentIndexes[] = $idx;
                            $isHit = true;
                            break;
                        }
                    }
                }

                if ($isHit) {
                    $correctCount++;
                }

                $annotationResults[] = [
                    'annotation_id' => $expectedId,
                    'text' => (string) ($expected['text'] ?? ''),
                    'start_token' => $expectedStart,
                    'end_token' => $expectedEnd,
                    'expected_label' => $expectedLabel,
                    'expected_label_name' => SyntacticAnalysisTaxonomy::labelName($expectedLabel),
                    'student_label' => $matchedStudent['label'] ?? null,
                    'student_label_name' => SyntacticAnalysisTaxonomy::labelName($matchedStudent['label'] ?? null),
                    'feedback' => $expected['feedback'] ?? null,
                    'is_correct' => $isHit,
                ];
            }

            $extraStudentAnnotations = [];
            if ($mode === 'free') {
                foreach ($studentAnnotations as $idx => $cand) {
                    if (! is_array($cand) || in_array($idx, $usedStudentIndexes, true)) {
                        continue;
                    }
                    $start = (int) ($cand['start_token'] ?? 0);
                    $end = (int) ($cand['end_token'] ?? 0);
                    $tokens = is_array($sentence['tokens'] ?? null) ? $sentence['tokens'] : [];
                    $slice = array_slice($tokens, $start, max(0, $end - $start + 1));

                    $extraStudentAnnotations[] = [
                        'text' => implode(' ', $slice),
                        'start_token' => $start,
                        'end_token' => $end,
                        'student_label' => $cand['label'] ?? null,
                        'student_label_name' => SyntacticAnalysisTaxonomy::labelName($cand['label'] ?? null),
                    ];
                }
            }

            $sentenceDetails[] = [
                'sentence_id' => $sentenceId,
                'text' => (string) ($sentence['text'] ?? ''),
                'tokens' => is_array($sentence['tokens'] ?? null) ? $sentence['tokens'] : [],
                'annotations' => $annotationResults,
                'extra_student_annotations' => $extraStudentAnnotations,
            ];
        }

        $accuracy = $totalExpected > 0 ? ($correctCount / $totalExpected) : 0.0;
        $score = round($accuracy * $questionPoints, 2);
        $isCorrect = $totalExpected > 0 && $correctCount === $totalExpected;

        return [
            'correct_count' => $correctCount,
            'total_expected' => $totalExpected,
            'accuracy' => round($accuracy, 4),
            'score' => $score,
            'is_correct' => $isCorrect,
            'sentences' => $sentenceDetails,
        ];
    }
}
