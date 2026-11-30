<?php

namespace App\Events;

use App\Models\ClassroomGroup;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MissionGroupUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public ClassroomGroup $group,
        public string $action = 'updated'
    ) {
        $this->group->loadMissing(['classroom', 'theme']);
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('classroom.monitor.'.$this->group->classroom?->uuid),
            new Channel('mission.group.'.$this->group->uuid),
        ];
    }

    public function broadcastAs(): string
    {
        return 'mission.group.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'group_uuid' => $this->group->uuid,
            'status' => $this->group->status,
            'play_code' => $this->group->play_code,
        ];
    }
}
