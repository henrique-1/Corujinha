<?php

namespace App\Jobs;

use App\Events\ProgrammingExecutionCompleted;
use App\Events\StudentAttemptUpdated;
use App\Models\StudentAnswer;
use App\Services\Programming\AutomataGraderService;
use App\Services\Programming\ProgrammingGraderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class ExecuteProgrammingSubmissionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 30;

    public function __construct(
        public int $studentAnswerId,
        public bool $isReview = false,
        public float $maxPoints = 1.0
    ) {}

    public function handle(
        ProgrammingGraderService $programmingGrader,
        AutomataGraderService $automataGrader
    ): void {
        $answer = StudentAnswer::with(['question', 'attempt.classroom'])->find($this->studentAnswerId);
        if (! $answer || ! $answer->question || ! $answer->attempt) {
            return;
        }

        $question = $answer->question;
        $rawSubmission = $this->isReview ? $answer->reviewed_answer : $answer->initial_answer;

        try {
            $grading = $question->isFormalAutomata()
                ? $automataGrader->grade($question, $rawSubmission, $this->maxPoints)
                : $programmingGrader->grade($question, $rawSubmission, $this->maxPoints);

            $updateData = [
                'execution_status' => 'completed',
                'execution_result' => $grading['execution_result'],
                'score' => $grading['score'],
                'is_correct_final' => $grading['is_correct'],
            ];

            if (! $this->isReview) {
                $updateData['is_correct_initial'] = $grading['is_correct'];
            }

            $answer->update($updateData);
        } catch (Throwable $e) {
            $answer->update([
                'execution_status' => 'failed',
                'execution_result' => [
                    'status' => 'runner_error',
                    'error' => 'Não foi possível executar o código no ambiente isolado: '.$e->getMessage(),
                ],
            ]);
        }

        $answer->refresh();
        $attempt = $answer->attempt;

        broadcast(new ProgrammingExecutionCompleted($attempt, $answer, $question->uuid));
        broadcast(new StudentAttemptUpdated($attempt));
    }
}
