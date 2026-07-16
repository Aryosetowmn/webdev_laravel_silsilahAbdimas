<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends Model
{
    use HasFactory;

    protected $primaryKey = 'user_id';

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
    ];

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

    public function parentChildRelation(): HasOne
    {
        return $this->hasOne(ParentChildRelation::class, 'child_id', 'user_id');
    }

    public function childRelations(): HasMany
    {
        return $this->hasMany(ParentChildRelation::class, 'parent_id', 'user_id')
            ->orderBy('child_order');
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
                'child_order',
                'source_page',
                'verification_status',
            ])
            ->withTimestamps()
            ->orderByPivot('child_order');
    }
}
