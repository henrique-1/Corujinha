<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MissionSubmission extends Model
{
    use HasFactory, HasPublicUuid;

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_SUBMITTED = 'submitted';

    protected $fillable = [
        'uuid',
        'classroom_group_id',
        'status',
        'answer_text',
        'used_clues',
        'clue_responses',
        'completed_at',
    ];

    protected $hidden = [
        'id',
        'classroom_group_id',
    ];

    protected function casts(): array
    {
        return [
            'used_clues' => 'array',
            'clue_responses' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClassroomGroup::class, 'classroom_group_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(MissionSubmissionMember::class)->orderBy('joined_at');
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::STATUS_SUBMITTED;
    }
}
