<?php

namespace App\Models;

use App\Enums\MarriageRole;
use App\Enums\MarriageStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Marriage extends Model
{
    use HasFactory;

    protected $primaryKey = 'marriage_id';

    protected $fillable = [
        'member_id',
        'spouse_id',
        'member_role',
        'spouse_role',
        'status',
        'marriage_order',
        'source_page',
        'source',
        'verification_status',
    ];

    protected $casts = [
        'member_id' => 'integer',
        'spouse_id' => 'integer',
        'member_role' => MarriageRole::class,
        'spouse_role' => MarriageRole::class,
        'status' => MarriageStatus::class,
        'marriage_order' => 'integer',
    ];

    /**
     * Limit a query to marriages involving at least one of the given people.
     *
     * A marriage is stored once, with member_id as its canonical lineage
     * owner. Core family members may also occur in spouse_id, so read paths
     * must treat both columns as participation in the same marriage row.
     *
     * @param  array<int>  $userIds
     */
    public function scopeInvolvingUsers(Builder $query, array $userIds): Builder
    {
        $userIds = collect($userIds)
            ->map(fn ($userId) => (int) $userId)
            ->filter(fn (int $userId) => $userId > 0)
            ->unique()
            ->values()
            ->all();

        if ($userIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $participants) use ($userIds): void {
            $participants
                ->whereIn('member_id', $userIds)
                ->orWhereIn('spouse_id', $userIds);
        });
    }

    public function scopeForParticipant(Builder $query, User|int $participant): Builder
    {
        $participantId = $participant instanceof User
            ? (int) $participant->getKey()
            : $participant;

        return $query->involvingUsers([$participantId]);
    }

    public function scopeForParticipantRole(
        Builder $query,
        User|int $participant,
        MarriageRole $role
    ): Builder {
        $participantId = $participant instanceof User
            ? (int) $participant->getKey()
            : $participant;

        return $query->where(function (Builder $participation) use ($participantId, $role): void {
            $participation
                ->where(function (Builder $member) use ($participantId, $role): void {
                    $member->where('member_id', $participantId)
                        ->where('member_role', $role->value);
                })
                ->orWhere(function (Builder $spouse) use ($participantId, $role): void {
                    $spouse->where('spouse_id', $participantId)
                        ->where('spouse_role', $role->value);
                });
        });
    }

    public function hasParticipant(User|int $participant): bool
    {
        $participantId = $participant instanceof User
            ? (int) $participant->getKey()
            : $participant;

        return (int) $this->member_id === $participantId
            || ($this->spouse_id !== null && (int) $this->spouse_id === $participantId);
    }

    public function otherParticipantIdFor(User|int $participant): ?int
    {
        $participantId = $participant instanceof User
            ? (int) $participant->getKey()
            : $participant;

        if ((int) $this->member_id === $participantId) {
            return $this->spouse_id === null ? null : (int) $this->spouse_id;
        }

        if ($this->spouse_id !== null && (int) $this->spouse_id === $participantId) {
            return (int) $this->member_id;
        }

        return null;
    }

    public function roleFor(User|int $participant): ?MarriageRole
    {
        $participantId = $participant instanceof User
            ? (int) $participant->getKey()
            : $participant;

        if ((int) $this->member_id === $participantId) {
            return $this->member_role;
        }

        if ($this->spouse_id !== null && (int) $this->spouse_id === $participantId) {
            return $this->spouse_role;
        }

        return null;
    }

    public function participantIdForRole(MarriageRole $role): ?int
    {
        if ($this->member_role === $role) {
            return (int) $this->member_id;
        }

        if ($this->spouse_role === $role && $this->spouse_id !== null) {
            return (int) $this->spouse_id;
        }

        return null;
    }

    public function participantForRole(MarriageRole $role): ?User
    {
        if ($this->member_role === $role) {
            return $this->member;
        }

        if ($this->spouse_role === $role && $this->spouse_id !== null) {
            return $this->spouse;
        }

        return null;
    }

    public function participantPositionForRole(MarriageRole $role): ?string
    {
        if ($this->member_role === $role) {
            return 'member';
        }

        if ($this->spouse_role === $role) {
            return 'spouse';
        }

        return null;
    }

    public function hasComplementaryRoles(): bool
    {
        return $this->member_role instanceof MarriageRole
            && $this->spouse_role === $this->member_role->opposite();
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id', 'user_id');
    }

    public function spouse(): BelongsTo
    {
        return $this->belongsTo(User::class, 'spouse_id', 'user_id');
    }

    public function childRelations(): HasMany
    {
        return $this->hasMany(ParentChildRelation::class, 'marriage_id', 'marriage_id')
            ->orderBy('child_order')
            ->orderBy('id');
    }

    public function children(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'parent_child_relations',
            'marriage_id',
            'child_id',
            'marriage_id',
            'user_id'
        )
            ->withPivot([
                'parent_id',
                'relationship_type',
                'lineage_order',
                'child_order',
                'source_page',
                'verification_status',
            ])
            ->withTimestamps()
            ->orderByPivot('child_order');
    }
}
