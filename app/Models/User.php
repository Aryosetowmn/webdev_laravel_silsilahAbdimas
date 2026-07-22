<?php

namespace App\Models;

use App\Enums\MarriageRole;
use App\Enums\PersonGender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory;

    protected $primaryKey = 'user_id';

    protected $appends = [
        'avatar_url',
    ];

    protected $fillable = [
        'family_tree_id',
        'legacy_family_tree_id',
        'parent_id',
        'parent_marriage_id',
        'child_order',
        'level',
        'is_family_member',
        'full_name',
        'address',
        'birth_year',
        'gender',
        'avatar',
        'source_page',
        'source_notes',
        'source',
        'verification_status',
    ];

    protected $casts = [
        'parent_id' => 'integer',
        'parent_marriage_id' => 'integer',
        'child_order' => 'integer',
        'level' => 'integer',
        'is_family_member' => 'boolean',
        'gender' => PersonGender::class,
    ];

    public function getAvatarUrlAttribute(): ?string
    {
        if ($this->avatar === null || trim((string) $this->avatar) === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $this->avatar) === 1) {
            return $this->avatar;
        }

        return Storage::disk(config('family_tree.avatar.disk'))->url($this->avatar);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id', 'user_id');
    }

    /**
     * Compatibility relation for the denormalized users.parent_id cache.
     */
    public function children(): HasMany
    {
        return $this->hasMany(User::class, 'parent_id', 'user_id');
    }

    public function parentMarriage(): BelongsTo
    {
        return $this->belongsTo(Marriage::class, 'parent_marriage_id', 'marriage_id');
    }

    public function marriages(): HasMany
    {
        return $this->hasMany(Marriage::class, 'member_id', 'user_id')
            ->orderBy('marriage_order');
    }

    public function marriagesAsSpouse(): HasMany
    {
        return $this->hasMany(Marriage::class, 'spouse_id', 'user_id');
    }

    /**
     * Query every marriage this person participates in, regardless of which
     * side stores the canonical lineage ownership.
     */
    public function participatingMarriagesQuery(): Builder
    {
        return Marriage::query()->forParticipant($this);
    }

    public function participatingMarriagesAsRoleQuery(MarriageRole $role): Builder
    {
        return Marriage::query()->forParticipantRole($this, $role);
    }

    public function roleInMarriage(Marriage $marriage): ?MarriageRole
    {
        return $marriage->roleFor($this);
    }

    public function nitAliases(): HasMany
    {
        return $this->hasMany(FamilyNitAlias::class, 'user_id', 'user_id')
            ->orderBy('nit');
    }

    public function parentChildRelation(): HasOne
    {
        return $this->hasOne(ParentChildRelation::class, 'child_id', 'user_id');
    }

    public function childRelations(): HasMany
    {
        return $this->hasMany(ParentChildRelation::class, 'parent_id', 'user_id')
            ->orderBy('lineage_order')
            ->orderBy('id');
    }

    public function relatedChildren(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'parent_child_relations',
            'parent_id',
            'child_id',
            'user_id',
            'user_id'
        )
            ->withPivot([
                'marriage_id',
                'relationship_type',
                'lineage_order',
                'child_order',
                'source_page',
                'verification_status',
            ])
            ->withTimestamps()
            ->orderByPivot('lineage_order');
    }
}
