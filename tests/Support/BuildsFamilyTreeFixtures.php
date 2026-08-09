<?php

namespace Tests\Support;

use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use App\Services\JwtAuthService;

trait BuildsFamilyTreeFixtures
{
    private static int $fixtureSequence = 0;

    protected function authenticateAs(
        User $user,
        array $abilities = ['profile:self', 'family:read', 'family:manage']
    ): User {
        $token = app(JwtAuthService::class)->generateToken($user, $abilities);
        $this->withHeader('Authorization', 'Bearer '.$token);
        $this->actingAs($user);

        return $user;
    }

    protected function createPersonFixture(array $attributes = []): User
    {
        self::$fixtureSequence++;

        $person = new User;
        $person->forceFill(array_merge([
            'family_tree_id' => 'fixture.'.self::$fixtureSequence,
            'nit' => 'legacy.'.self::$fixtureSequence,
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
        bool $isBiological = true,
        ?int $lineageOrder = null
    ): ParentChildRelation {
        $relation = new ParentChildRelation;
        $relation->forceFill([
            'parent_id' => $parent->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $marriage?->marriage_id,
            'child_order' => $childOrder,
            'is_biological' => $isBiological,
            'lineage_order' => $lineageOrder ?? $childOrder ?? 1,
        ]);
        $relation->save();

        return $relation;
    }
}
