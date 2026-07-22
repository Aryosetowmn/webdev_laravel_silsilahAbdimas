<?php

namespace App\Services;

use App\Models\User;
use InvalidArgumentException;

class FamilyNitService
{
    public function childNit(User $parent, int $lineageOrder): string
    {
        $parentNit = trim((string) $parent->legacy_family_tree_id);

        if ($parentNit === '') {
            throw new InvalidArgumentException('Parent NIT must not be empty.');
        }

        if ($lineageOrder < 1) {
            throw new InvalidArgumentException('lineage_order must be a positive integer.');
        }

        return $parentNit.'.'.$lineageOrder;
    }
}
