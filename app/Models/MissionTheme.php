<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MissionTheme extends Model
{
    use HasFactory, HasPublicUuid;

    protected $fillable = [
        'uuid',
        'mission_proposal_id',
        'title',
        'description',
        'icon',
        'position',
    ];

    protected $hidden = [
        'id',
        'mission_proposal_id',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(MissionProposal::class, 'mission_proposal_id');
    }

    public function groups(): HasMany
    {
        return $this->hasMany(ClassroomGroup::class);
    }
}
