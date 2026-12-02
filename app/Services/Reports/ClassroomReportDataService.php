<?php

namespace App\Services\Reports;

use App\Models\Classroom;
use App\Models\Question;
use App\Models\StudentAnswer;

class ClassroomReportDataService
{
    public function __construct(
        protected MissionClassroomReportDataService $missionReportDataService
    ) {}

    /**
     * Extrai e calcula todas as métricas pedagógicas da sala de aula.
     *
     * @return array<string, mixed>
     */
    public function getData(Classroom $classroom): array
    {
        if ($classroom->isMissionMode()) {
            return $this->missionReportDataService->getData($classroom);
        }

        $classroom->loadMissing([
            'assessment.questions.options',
            'studentAttempts.answers.question.options',
            'user',
        ]);

        $assessment = $classroom->assessment;
        $questions = $assessment?->questions ?? collect();
        $attempts = $classroom->studentAttempts;

        $totalStudents = $attempts->count();
        $completedAttempts = $attempts->where('status', 'completed');
        $completedCount = $completedAttempts->count();

        // Questões e estatísticas por questão
        $questionStats = [];
        $totalTimeAllAnswers = 0;
        $totalAnswersCount = 0;

        foreach ($questions as $qIndex => $question) {
            $typeMeta = $this->resolveQuestionTypeMeta($question);
            $correctCount = 0;
            $wrongCount = 0;
            $unansweredCount = 0;
            $pendingGradingCount = 0;
            $timeSpentTotal = 0;
            $answersCountForQ = 0;

            foreach ($attempts as $attempt) {
                $ans = $attempt->answers->firstWhere('question_id', $question->id);
                if (! $ans || empty($ans->initial_answer)) {
                    $unansweredCount++;
                } elseif ($this->isPendingManualGrading($question, $ans)) {
                    $pendingGradingCount++;
                } elseif ($this->isAnswerCorrect($ans)) {
                    $correctCount++;
                } else {
                    $wrongCount++;
                }

                if ($ans && $ans->time_spent_seconds !== null) {
                    $timeSpentTotal += (int) $ans->time_spent_seconds;
                    $answersCountForQ++;
                    $totalTimeAllAnswers += (int) $ans->time_spent_seconds;
                    $totalAnswersCount++;
                }
            }

            $attemptCount = $correctCount + $wrongCount;
            $accuracyRate = $attemptCount > 0 ? round(($correctCount / $attemptCount) * 100, 1) : 0.0;
            $avgTimeQ = $answersCountForQ > 0 ? round($timeSpentTotal / $answersCountForQ, 1) : 0.0;

            $questionStats[$question->id] = [
                'index' => $qIndex + 1,
                'id' => $question->id,
                'question_type' => $typeMeta['type'],
                'question_type_label' => $typeMeta['label'],
                'prompt' => $question->prompt,
                'support_title' => $question->support_title,
                'correct_count' => $correctCount,
                'wrong_count' => $wrongCount,
                'unanswered_count' => $unansweredCount,
                'pending_grading_count' => $pendingGradingCount,
                'accuracy_rate' => $accuracyRate,
                'avg_time_seconds' => $avgTimeQ,
            ];
        }

        // Questão com mais acertos e com mais erros (ignorando questões sem correção concluída)
        $gradedStats = collect($questionStats)->filter(fn (array $s) => ($s['correct_count'] + $s['wrong_count']) > 0);
        $mostCorrectQuestion = $gradedStats->sortByDesc('correct_count')->first();
        $mostWrongQuestion = $gradedStats->sortByDesc('wrong_count')->first();

        // Média geral da sala e tempo médio
        $totalQuestions = $questions->count();
        $overallClassroomAccuracy = 0.0;
        $totalScoreSum = 0;

        // Dados por estudante
        $studentRows = [];
        foreach ($attempts as $attempt) {
            $studentCorrectCount = 0;
            $studentTimeTotal = 0;
            $answersPerQuestion = [];

            foreach ($questions as $question) {
                $ans = $attempt->answers->firstWhere('question_id', $question->id);
                $isCorrect = $ans ? $this->isAnswerCorrect($ans) : false;
                if ($isCorrect) {
                    $studentCorrectCount++;
                }

                $timeSpent = (int) ($ans?->time_spent_seconds ?? 0);
                $studentTimeTotal += $timeSpent;

                $answersPerQuestion[$question->id] = [
                    'answer' => $this->formatAnswerForReport($question, $ans),
                    'is_correct' => $isCorrect,
                    'pending_grading' => $this->isPendingManualGrading($question, $ans),
                    'time_seconds' => $timeSpent,
                ];
            }

            $studentAccuracy = $totalQuestions > 0 ? round(($studentCorrectCount / $totalQuestions) * 100, 1) : 0.0;
            $studentAvgTime = $totalQuestions > 0 ? round($studentTimeTotal / $totalQuestions, 1) : 0.0;
            $totalScoreSum += $studentAccuracy;

            $studentRows[] = [
                'attempt_id' => $attempt->id,
                'student_name' => $attempt->student_name,
                'access_code' => $attempt->access_code,
                'status' => $attempt->status === 'completed' ? 'Concluído' : 'Em Andamento',
                'raw_status' => $attempt->status,
                'started_at' => $attempt->created_at ? $attempt->created_at->format('d/m/Y H:i') : '-',
                'finished_at' => $attempt->completed_at ? $attempt->completed_at->format('d/m/Y H:i') : '-',
                'tab_switches_count' => (int) ($attempt->tab_switches_count ?? 0),
                'correct_count' => $studentCorrectCount,
                'total_questions' => $totalQuestions,
                'accuracy_percentage' => $studentAccuracy,
                'student_avg_time_seconds' => $studentAvgTime,
                'total_time_seconds' => $studentTimeTotal,
                'answers_per_question' => $answersPerQuestion,
            ];
        }

        if ($totalStudents > 0) {
            $overallClassroomAccuracy = round($totalScoreSum / $totalStudents, 1);
        }

        $overallAverageResponseTime = $totalAnswersCount > 0 ? round($totalTimeAllAnswers / $totalAnswersCount, 1) : 0.0;

        return [
            'classroom' => $classroom,
            'assessment' => $assessment,
            'questions' => $questions,
            'total_students' => $totalStudents,
            'completed_count' => $completedCount,
            'classroom_accuracy' => $overallClassroomAccuracy,
            'overall_avg_response_time' => $overallAverageResponseTime,
            'most_correct_question' => $mostCorrectQuestion,
            'most_wrong_question' => $mostWrongQuestion,
            'question_stats' => $questionStats,
            'students' => collect($studentRows)->sortByDesc('accuracy_percentage')->values()->all(),
        ];
    }

    /**
     * @return array{type: string, label: string}
     */
    private function resolveQuestionTypeMeta(Question $question): array
    {
        if ($question->isEssay()) {
            return ['type' => 'essay', 'label' => 'Dissertativa'];
        }
        if ($question->isSyntacticAnalysis()) {
            return ['type' => 'syntactic_analysis', 'label' => 'Análise Sintática'];
        }
        if ($question->isDirectInput()) {
            return ['type' => 'direct_input', 'label' => 'Matemática (Resposta Direta)'];
        }
        if ($question->isDescriptorsQuestion()) {
            return ['type' => 'descriptors', 'label' => 'Descritores'];
        }

        return ['type' => 'multiple_choice', 'label' => 'Alternativa Simples'];
    }

    private function isAnswerCorrect(StudentAnswer $ans): bool
    {
        if ($ans->is_manually_graded) {
            return (bool) $ans->is_correct_final;
        }

        return (bool) $ans->is_correct_initial;
    }

    private function isPendingManualGrading(Question $question, ?StudentAnswer $ans): bool
    {
        return $question->isEssay()
            && $ans !== null
            && trim((string) $ans->initial_answer) !== ''
            && ! $ans->is_manually_graded;
    }

    private function formatAnswerForReport(Question $question, ?StudentAnswer $ans): string
    {
        if (! $ans || $ans->initial_answer === null || trim((string) $ans->initial_answer) === '') {
            return 'N/A';
        }

        if ($question->isEssay()) {
            $plain = trim(html_entity_decode(strip_tags((string) $ans->initial_answer), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $plain = (string) preg_replace('/\s+/', ' ', $plain);
            if ($ans->is_manually_graded) {
                $scoreText = $ans->score !== null ? number_format((float) $ans->score, 2, ',', '.') : '0,00';

                return $plain.' [Nota: '.$scoreText.']';
            }

            return $plain.' [Aguardando correção]';
        }

        if ($question->isSyntacticAnalysis()) {
            $decoded = json_decode((string) $ans->initial_answer, true);
            $parts = [];
            if (is_array($decoded)) {
                foreach ($decoded as $sentenceEntry) {
                    foreach ((array) ($sentenceEntry['annotations'] ?? []) as $ann) {
                        $cat = trim((string) ($ann['category'] ?? ''));
                        $txt = trim((string) ($ann['text'] ?? ''));
                        if ($cat !== '' || $txt !== '') {
                            $parts[] = trim($cat.': '.$txt, ': ');
                        }
                    }
                }
            }

            $summary = ! empty($parts) ? implode(' | ', $parts) : 'Análise enviada';
            if ($ans->score !== null) {
                $summary .= ' [Nota: '.number_format((float) $ans->score, 2, ',', '.').']';
            }

            return $summary;
        }

        if ($question->isDirectInput()) {
            $text = trim((string) $ans->initial_answer);
            if ($ans->hasResolutionImage()) {
                $text .= ' [Com foto da resolução]';
            }

            return $text;
        }

        return trim((string) $ans->initial_answer);
    }
}
