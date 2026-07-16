<?php

namespace App\Models;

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
        'marriage_order',
        'source_page',
        'source',
        'verification_status',
        // Request compatibility while callers migrate to the normalized names.
        'person_user_id',
        'spouse_user_id',
    ];

    protected $casts = [
        'member_id' => 'integer',
        'spouse_id' => 'integer',
        'marriage_order' => 'integer',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id', 'user_id');
    }

    /**
     * Compatibility alias for code written against person_user_id.
     */
    public function person(): BelongsTo
    {
        return $this->member();
    }

    public function spouse(): BelongsTo
    {
        return $this->belongsTo(User::class, 'spouse_id', 'user_id');
    }

    public function childRelations(): HasMany
    {
        return $this->hasMany(ParentChildRelation::class, 'marriage_id', 'marriage_id')
            ->orderBy('child_order');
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
                'child_order',
                'source_page',
                'verification_status',
            ])
            ->withTimestamps()
            ->orderByPivot('child_order');
    }

    public function getPersonUserIdAttribute(): ?int
    {
        return $this->member_id;
    }

    public function setPersonUserIdAttribute($value): void
    {
        $this->attributes['member_id'] = $value;
    }

    public function getSpouseUserIdAttribute(): ?int
    {
        return $this->spouse_id;
    }

    public function setSpouseUserIdAttribute($value): void
    {
        $this->attributes['spouse_id'] = $value;
    }
}
