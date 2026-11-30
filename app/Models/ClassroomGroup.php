<?php

namespace App\Models;

use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClassroomGroup extends Model
{
    use HasFactory, HasPublicUuid;

    public const STATUS_WAITING = 'waiting';

    public const STATUS_DRAFTING = 'drafting';

    public const STATUS_PUBLISHED = 'published';

    private const CODE_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    protected $fillable = [
        'uuid',
        'classroom_id',
        'name',
        'join_code',
        'mission_theme_id',
        'challenge_title',
        'status',
        'play_code',
        'published_at',
    ];

    protected $hidden = [
        'id',
        'classroom_id',
        'mission_theme_id',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(MissionTheme::class, 'mission_theme_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ClassroomGroupMember::class)->orderBy('joined_at');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(MissionCard::class)->orderBy('position')->orderBy('id');
    }

    public function challengeCards(): HasMany
    {
        return $this->cards()->where('type', MissionCard::TYPE_CHALLENGE);
    }

    public function clueCards(): HasMany
    {
        return $this->cards()->where('type', MissionCard::TYPE_CLUE);
    }

    public function solutionCards(): HasMany
    {
        return $this->cards()->where('type', MissionCard::TYPE_SOLUTION);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(MissionSubmission::class)->latest();
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED && ! empty($this->play_code);
    }

    public function hasLockedTheme(): bool
    {
        return $this->mission_theme_id !== null && $this->status !== self::STATUS_WAITING;
    }

    /**
     * Gera um código único para entrada do grupo criador (padrão GRP-XXXXXX).
     */
    public static function generateUniqueJoinCode(string $prefix = 'GRP'): string
    {
        return self::generateUniqueCodeForColumn('join_code', $prefix);
    }

    /**
     * Gera um código único para resolução da missão por outros alunos (padrão MIS-XXXXXX).
     */
    public static function generateUniquePlayCode(string $prefix = 'MIS'): string
    {
        return self::generateUniqueCodeForColumn('play_code', $prefix);
    }

    private static function generateUniqueCodeForColumn(string $column, string $prefix): string
    {
        $maxIndex = strlen(self::CODE_ALPHABET) - 1;

        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= self::CODE_ALPHABET[random_int(0, $maxIndex)];
            }
            $code = $prefix.'-'.$suffix;
        } while (self::where($column, $code)->exists());

        return $code;
    }
}
