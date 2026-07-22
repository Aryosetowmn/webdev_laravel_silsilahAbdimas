<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyRelationCrudApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_child_can_move_to_another_marriage_of_the_same_parent(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-1',
            'level' => 1,
            'full_name' => 'ROOT',
        ]);
        $rootMarriage = $this->createMarriageFixture(
            $root,
            $this->externalSpouse('PASANGAN ROOT'),
            1
        );
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => 'NIT-1.1',
            'level' => 2,
            'full_name' => 'PARENT DUA PERNIKAHAN',
        ]);
        $this->createParentChildRelationFixture($root, $parent, $rootMarriage, 1, lineageOrder: 1);
        $firstMarriage = $this->createMarriageFixture(
            $parent,
            $this->externalSpouse('PASANGAN PERTAMA'),
            1
        );
        $secondMarriage = $this->createMarriageFixture(
            $parent,
            $this->externalSpouse('PASANGAN KEDUA'),
            2
        );

        $movedChild = $this->child('ID-LAMA-A', 'ANAK YANG DIPINDAHKAN');
        $remainingChild = $this->child('ID-LAMA-B', 'ANAK YANG TETAP');
        $targetChild = $this->child('ID-LAMA-C', 'ANAK DI PERNIKAHAN KEDUA');
        $movedRelation = $this->createParentChildRelationFixture(
            $parent,
            $movedChild,
            $firstMarriage,
            1,
            lineageOrder: 1
        );
        $this->createParentChildRelationFixture(
            $parent,
            $remainingChild,
            $firstMarriage,
            2,
            lineageOrder: 2
        );
        $this->createParentChildRelationFixture(
            $parent,
            $targetChild,
            $secondMarriage,
            1,
            lineageOrder: 3
        );
        $this->authenticateAs($parent);

        $this->getJson('/api/parent-child-relations/'.$movedRelation->id)
            ->assertOk()
            ->assertJsonPath('data.relation_id', $movedRelation->id)
            ->assertJsonPath('data.marriage_id', $firstMarriage->marriage_id)
            ->assertJsonPath('data.child.user_id', $movedChild->user_id);

        $this->patchJson('/api/parent-child-relations/'.$movedRelation->id, [
            'marriage_id' => $secondMarriage->marriage_id,
        ])
            ->assertOk()
            ->assertJsonPath('data.marriage_id', $secondMarriage->marriage_id)
            ->assertJsonPath('data.child_order', 2)
            ->assertJsonPath('data.child.family_tree_id', '1.1.1.2.2')
            ->assertJsonPath('data.child.level', 3)
            ->assertJsonPath('data.child.verification_status', 'unverified');

        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $movedRelation->id,
            'parent_id' => $parent->user_id,
            'marriage_id' => $secondMarriage->marriage_id,
            'child_order' => 2,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $remainingChild->user_id,
            'family_tree_id' => '1.1.1.1.1',
            'parent_marriage_id' => $firstMarriage->marriage_id,
            'child_order' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $targetChild->user_id,
            'family_tree_id' => '1.1.1.2.1',
            'parent_marriage_id' => $secondMarriage->marriage_id,
            'child_order' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $movedChild->user_id,
            'family_tree_id' => '1.1.1.2.2',
            'parent_marriage_id' => $secondMarriage->marriage_id,
            'child_order' => 2,
        ]);
    }

    public function test_child_cannot_move_to_a_marriage_owned_by_another_parent(): void
    {
        $firstParent = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => 'NIT-1.1',
            'level' => 2,
        ]);
        $secondParent = $this->createPersonFixture([
            'family_tree_id' => '1.2',
            'legacy_family_tree_id' => 'NIT-1.2',
            'level' => 2,
        ]);
        $sourceMarriage = $this->createMarriageFixture(
            $firstParent,
            $this->externalSpouse('PASANGAN FIRST PARENT'),
            1
        );
        $foreignMarriage = $this->createMarriageFixture(
            $secondParent,
            $this->externalSpouse('PASANGAN SECOND PARENT'),
            1
        );
        $child = $this->child('1.1.1.1', 'ANAK FIRST PARENT');
        $relation = $this->createParentChildRelationFixture($firstParent, $child, $sourceMarriage, 1);
        $this->authenticateAs($firstParent);

        $this->patchJson('/api/parent-child-relations/'.$relation->id, [
            'marriage_id' => $foreignMarriage->marriage_id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('marriage_id');

        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $relation->id,
            'parent_id' => $firstParent->user_id,
            'marriage_id' => $sourceMarriage->marriage_id,
            'child_order' => 1,
        ]);
    }

    private function externalSpouse(string $name)
    {
        return $this->createPersonFixture([
            'family_tree_id' => null,
            'legacy_family_tree_id' => null,
            'level' => null,
            'is_family_member' => false,
            'full_name' => $name,
        ]);
    }

    private function child(string $familyTreeId, string $name)
    {
        return $this->createPersonFixture([
            'family_tree_id' => $familyTreeId,
            'legacy_family_tree_id' => 'NIT-'.$familyTreeId,
            'level' => 3,
            'full_name' => $name,
        ]);
    }
}
