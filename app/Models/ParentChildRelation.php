<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentChildRelation extends Model
{
    use HasFactory;

    protected $fillable = [
        'parent_id',
        'child_id',
        'marriage_id',
        'is_biological',
        'lineage_order',
        'child_order',
    ];

    protected $casts = [
        'parent_id' => 'integer',
        'child_id' => 'integer',
        'marriage_id' => 'integer',
        'is_biological' => 'boolean',
        'lineage_order' => 'integer',
        'child_order' => 'integer',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_id', 'user_id');
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(User::class, 'child_id', 'user_id');
    }

    public function marriage(): BelongsTo
    {
        return $this->belongsTo(Marriage::class, 'marriage_id', 'marriage_id');
    }
}
