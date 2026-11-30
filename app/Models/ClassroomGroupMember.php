<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassroomGroupMember extends Model
{
    use HasFactory, HasPublicUuid;

    protected $fillable = [
        'uuid',
        'classroom_group_id',
        'student_name',
        'device_identifier',
        'joined_at',
    ];

    protected $hidden = [
        'id',
        'classroom_group_id',
    ];

    protected function casts(): array
    {
        return [
            'joined_at' => 'datetime',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClassroomGroup::class, 'classroom_group_id');
    }
}
