<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MissionSubmissionMember extends Model
{
    use HasFactory, HasPublicUuid;

    protected $fillable = [
        'uuid',
        'mission_submission_id',
        'student_name',
        'device_identifier',
        'joined_at',
    ];

    protected $hidden = [
        'id',
        'mission_submission_id',
    ];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(MissionSubmission::class, 'mission_submission_id');
    }
}
