<?php

namespace App\Support;

use App\Models\ParentChildRelation;
use App\Models\User;
use BackedEnum;

class PersonResponse
{
    public function identity(User $person): array
    {
        $gender = $person->gender;

        return [
            'user_id' => (int) $person->getKey(),
            'nit' => $person->legacy_family_tree_id,
            'family_tree_id' => $person->family_tree_id,
            'level' => $person->level === null ? null : (int) $person->level,
            'full_name' => $person->full_name,
            'gender' => $gender instanceof BackedEnum
                ? $gender->value
                : ($gender === null ? null : (string) $gender),
            'address' => $person->address,
            'birth_year' => $person->birth_year,
            'avatar' => $person->avatar,
            'avatar_url' => $person->avatar_url,
        ];
    }

    public function present(User $person): array
    {
        return $this->identity($person) + [
            'source' => $person->source,
            'source_page' => $person->source_page,
            'source_notes' => $person->source_notes,
            'verification_status' => $person->verification_status,
        ];
    }

    public function presentNullable(?User $person): ?array
    {
        return $person === null ? null : $this->present($person);
    }

    public function presentWithParentRelation(User $person): array
    {
        $person->loadMissing('parentChildRelation');

        return $this->present($person) + [
            'parent_relation' => $person->parentChildRelation instanceof ParentChildRelation
                ? $this->relationFields($person->parentChildRelation)
                : null,
        ];
    }

    public function relationFields(ParentChildRelation $relation): array
    {
        $relationshipType = $relation->relationship_type;

        return [
            'relation_id' => (int) $relation->getKey(),
            'parent_id' => (int) $relation->parent_id,
            'child_id' => (int) $relation->child_id,
            'marriage_id' => $this->nullableInt($relation->marriage_id),
            'relationship_type' => $relationshipType instanceof BackedEnum
                ? $relationshipType->value
                : ($relationshipType === null ? null : (string) $relationshipType),
            'lineage_order' => $this->nullableInt($relation->lineage_order),
            'child_order' => $this->nullableInt($relation->child_order),
        ];
    }

    public function presentChildRelation(ParentChildRelation $relation): array
    {
        $relation->loadMissing('child');

        return $this->relationFields($relation) + [
            'child' => $relation->child instanceof User
                ? $this->present($relation->child)
                : null,
        ];
    }

    public function presentFlattenedChildRelation(ParentChildRelation $relation): array
    {
        $relation->loadMissing('child');

        return $this->relationFields($relation) + (
            $relation->child instanceof User ? $this->present($relation->child) : []
        );
    }

    private function nullableInt($value): ?int
    {
        return $value === null ? null : (int) $value;
    }
}
