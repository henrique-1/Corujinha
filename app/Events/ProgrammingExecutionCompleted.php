<?php

namespace App\Events;

use App\Models\StudentAnswer;
use App\Models\StudentAttempt;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProgrammingExecutionCompleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public StudentAttempt $attempt,
        public StudentAnswer $answer,
        public string $questionUuid
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('student.attempt.'.$this->attempt->uuid),
        ];
    }

    public function broadcastAs(): string
    {
        return 'programming.completed';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'question_id' => $this->questionUuid,
            'execution_status' => $this->answer->execution_status,
            'is_correct_initial' => (bool) $this->answer->is_correct_initial,
            'is_correct_final' => (bool) $this->answer->is_correct_final,
            'score' => $this->answer->score,
            'execution_result' => $this->answer->execution_result,
        ];
    }
}
