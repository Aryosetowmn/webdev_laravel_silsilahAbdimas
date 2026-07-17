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
}
