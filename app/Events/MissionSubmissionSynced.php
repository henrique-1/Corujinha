<?php

namespace App\Events;

use App\Models\MissionSubmission;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MissionSubmissionSynced implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>|null  $focusPayload
     */
    public function __construct(
        public MissionSubmission $submission,
        public string $action,
        public ?string $clientId = null,
        public ?string $actorName = null,
        public ?array $focusPayload = null,
    ) {
        $this->submission->loadMissing(['group.classroom', 'members']);
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new Channel('mission.submission.'.$this->submission->uuid),
        ];

        $classroomUuid = $this->submission->group?->classroom?->uuid;
        if (! in_array($this->action, ['editing_focus', 'editing_cursor'], true) && $classroomUuid) {
            $channels[] = new PrivateChannel('classroom.monitor.'.$classroomUuid);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'mission.submission.synced';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'client_id' => $this->clientId,
            'actor_name' => $this->actorName,
            'submission' => [
                'uuid' => $this->submission->uuid,
                'status' => $this->submission->status,
                'answer_text' => $this->submission->answer_text ?? '',
                'used_clues' => $this->submission->used_clues ?? [],
                'clue_responses' => $this->submission->clue_responses ?? [],
                'members' => $this->submission->members->pluck('student_name')->values()->all(),
            ],
            'focus' => $this->focusPayload,
        ];
    }
}
