<?php

namespace App\Services;

use App\Models\User;
use InvalidArgumentException;

class FamilyTreeIdService
{
    public function spouseId(User $person, int $marriageOrder): string
    {
        $personId = $this->personId($person);
        $this->assertPositive($marriageOrder, 'marriage_order');

        return $personId.'.0.'.$marriageOrder;
    }

    public function childId(User $parent, int $marriageOrder, int $childOrder): string
    {
        $parentId = $this->personId($parent);
        $parentLevel = (int) $parent->level;

        if ($parentLevel < 1) {
            throw new InvalidArgumentException('Parent level must be an explicit positive integer.');
        }

        $this->assertPositive($marriageOrder, 'marriage_order');
        $this->assertPositive($childOrder, 'child_order');

        if ($parentLevel === 1 && $marriageOrder === 1) {
            return $parentId.'.'.$childOrder;
        }

        return $parentId.'.'.$marriageOrder.'.'.$childOrder;
    }

    private function personId(User $person): string
    {
        $personId = trim((string) $person->family_tree_id);

        if ($personId === '') {
            throw new InvalidArgumentException('Person family_tree_id must not be empty.');
        }

        return $personId;
    }

    private function assertPositive(int $value, string $field): void
    {
        if ($value < 1) {
            throw new InvalidArgumentException($field.' must be a positive integer.');
        }
    }
}
