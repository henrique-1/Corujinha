<?php

namespace App\Events;

use App\Models\StudentAttempt;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class StudentDeviceAuthorized implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(public StudentAttempt $attempt)
    {
        $this->attempt->loadMissing('classroom');
    }

    /**
     * Canal não enumerável da sala de aula para notificar o estudante aguardando liberação.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('classroom.player.'.$this->attempt->classroom?->broadcast_key),
        ];
    }

    /**
     * Nome do evento no broadcast.
     */
    public function broadcastAs(): string
    {
        return 'student.device.authorized';
    }

    /**
     * Dados mínimos enviados sem expor PII do estudante.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'attempt_id' => $this->attempt->uuid,
            'is_device_authorized' => (bool) $this->attempt->is_device_authorized,
            'redirect_url' => route('estudante.player', ['code' => $this->attempt->classroom?->code], false),
        ];
    }
}
