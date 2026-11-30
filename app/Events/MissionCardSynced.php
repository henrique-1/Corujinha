<?php

namespace App\Events;

use App\Models\ClassroomGroup;
use App\Models\MissionCard;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MissionCardSynced implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  array<string, mixed>|null  $cardPayload
     * @param  array<string, mixed>|null  $focusPayload
     */
    public function __construct(
        public ClassroomGroup $group,
        public string $action,
        public ?string $clientId = null,
        public ?string $actorName = null,
        public ?array $cardPayload = null,
        public ?array $focusPayload = null,
    ) {
        $this->group->loadMissing(['classroom', 'theme', 'members']);
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new Channel('mission.group.'.$this->group->uuid),
        ];

        if (! in_array($this->action, ['editing_focus', 'editing_cursor', 'editing_selection'], true) && $this->group->classroom?->uuid) {
            $channels[] = new PrivateChannel('classroom.monitor.'.$this->group->classroom->uuid);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'mission.card.synced';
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
            'group' => [
                'uuid' => $this->group->uuid,
                'status' => $this->group->status,
                'play_code' => $this->group->play_code,
                'challenge_title' => $this->group->challenge_title,
                'members' => $this->group->members->pluck('student_name')->values()->all(),
            ],
            'card' => $this->cardPayload,
            'focus' => $this->focusPayload,
        ];
    }

    /**
     * Serializa um MissionCard para sincronização no workspace.
     *
     * @return array<string, mixed>
     */
    public static function serializeCard(MissionCard $card): array
    {
        return [
            'uuid' => $card->uuid,
            'type' => $card->type,
            'card_mode' => $card->card_mode ?? MissionCard::MODE_TEXT,
            'title' => $card->title,
            'content' => $card->content,
            'extra_data' => $card->extra_data,
            'image_url' => $card->hasImage() ? route('midia.missao_card', $card, false) : null,
            'position' => $card->position,
        ];
    }
}
