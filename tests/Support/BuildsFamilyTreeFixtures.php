<?php

namespace Tests\Support;

use App\Enums\ParentChildRelationshipType;
use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

trait BuildsFamilyTreeFixtures
{
    private static int $fixtureSequence = 0;

    protected function authenticateAs(
        User $user,
        array $abilities = ['profile:self', 'family:read', 'family:manage']
    ): User {
        Sanctum::actingAs($user, $abilities, 'sanctum');

        return $user;
    }

    protected function createPersonFixture(array $attributes = []): User
    {
        self::$fixtureSequence++;

        $person = new User;
        $person->forceFill(array_merge([
            'family_tree_id' => 'fixture.'.self::$fixtureSequence,
            'legacy_family_tree_id' => 'legacy.'.self::$fixtureSequence,
            'parent_id' => null,
            'parent_marriage_id' => null,
            'child_order' => null,
            'level' => 1,
            'is_family_member' => true,
            'full_name' => 'Fixture Person '.self::$fixtureSequence,
            'gender' => null,
            'address' => null,
            'birth_year' => null,
            'avatar' => null,
        ], $attributes));
        $person->save();

        return $person;
    }

    protected function createMarriageFixture(
        User $member,
        User $spouse,
        int $marriageOrder
    ): Marriage {
        $marriage = new Marriage;
        $marriage->forceFill([
            'member_id' => $member->user_id,
            'spouse_id' => $spouse->user_id,
            'member_role' => null,
            'spouse_role' => null,
            'marriage_order' => $marriageOrder,
        ]);
        $marriage->save();

        return $marriage;
    }

    protected function createParentChildRelationFixture(
        User $parent,
        User $child,
        ?Marriage $marriage,
        ?int $childOrder,
        ParentChildRelationshipType|string $relationshipType = ParentChildRelationshipType::BIOLOGICAL,
        ?int $lineageOrder = null
    ): ParentChildRelation {
        $relationshipType = $relationshipType instanceof ParentChildRelationshipType
            ? $relationshipType->value
            : $relationshipType;
        $relation = new ParentChildRelation;
        $relation->forceFill([
            'parent_id' => $parent->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $marriage?->marriage_id,
            'child_order' => $childOrder,
            'relationship_type' => $relationshipType,
            'lineage_order' => $lineageOrder ?? $childOrder ?? 1,
        ]);
        $relation->save();

        return $relation;
    }
}
