<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MissionCard extends Model
{
    use HasFactory, HasPublicUuid;

    public const TYPE_CHALLENGE = 'challenge';

    public const TYPE_CLUE = 'clue';

    public const TYPE_SOLUTION = 'solution';

    public const MODE_TEXT = 'text';

    public const MODE_CHOICE = 'choice';

    public const MODE_ORDERING = 'ordering';

    protected $fillable = [
        'uuid',
        'classroom_group_id',
        'type',
        'card_mode',
        'title',
        'content',
        'image_path',
        'extra_data',
        'position',
    ];

    protected $hidden = [
        'id',
        'classroom_group_id',
    ];

    protected function casts(): array
    {
        return [
            'extra_data' => 'array',
            'position' => 'integer',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClassroomGroup::class, 'classroom_group_id');
    }

    public function hasImage(): bool
    {
        return ! empty($this->image_path);
    }
}
