<?php

namespace Tests\Feature;

use App\Enums\ParentChildRelationshipType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyAdoptionApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_adopted_child_can_be_created_without_a_marriage_and_is_exposed_recursively(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'full_name' => 'Parent Adoption',
        ]);
        $this->authenticateAs($parent);

        $response = $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'relationship_type' => 'adopted',
            'full_name' => 'Anak Adopsi Personal',
            'address' => null,
            'birth_year' => null,
        ])
            ->assertCreated()
            ->assertJsonPath('data.parent_id', $parent->user_id)
            ->assertJsonPath('data.marriage_id', null)
            ->assertJsonPath('data.relationship_type', 'adopted')
            ->assertJsonPath('data.lineage_order', 1)
            ->assertJsonPath('data.child_order', null)
            ->assertJsonPath('data.nit', '1.1')
            ->assertJsonPath('data.family_tree_id', '1.a.1')
            ->assertJsonPath('data.level', 2);

        $childId = (int) $response->json('data.user_id');
        $relationId = (int) $response->json('data.relation_id');

        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $relationId,
            'parent_id' => $parent->user_id,
            'child_id' => $childId,
            'marriage_id' => null,
            'relationship_type' => 'adopted',
            'lineage_order' => 1,
            'child_order' => null,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $childId,
            'legacy_family_tree_id' => '1.1',
            'family_tree_id' => '1.a.1',
            'parent_id' => $parent->user_id,
            'parent_marriage_id' => null,
            'child_order' => null,
        ]);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonPath('data.nit', '1')
            ->assertJsonPath('data.adopted_children.0.relation_id', $relationId)
            ->assertJsonPath('data.adopted_children.0.relationship_type', 'adopted')
            ->assertJsonPath('data.adopted_children.0.family_tree_id', '1.a.1')
            ->assertJsonPath('data.adopted_children.0.adopted_children', []);

        $this->getJson('/api/family-members/'.$childId)
            ->assertOk()
            ->assertJsonPath('data.parent_relation.relation_id', $relationId)
            ->assertJsonPath('data.parent_relation.relationship_type', 'adopted')
            ->assertJsonPath('data.parent_relation.marriage_id', null);
    }

    public function test_adoption_is_not_auto_attached_when_parent_later_marries(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
        ]);
        $this->authenticateAs($parent);

        $childResponse = $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'relationship_type' => 'adopted',
            'full_name' => 'Adopted Before Marriage',
        ])->assertCreated();

        $relationId = (int) $childResponse->json('data.relation_id');
        $childNit = $childResponse->json('data.nit');
        $childFamilyTreeId = $childResponse->json('data.family_tree_id');

        $marriageResponse = $this->postJson('/api/family-members/'.$parent->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse' => ['full_name' => 'Pasangan Setelah Adoption'],
        ])->assertCreated();

        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $relationId,
            'marriage_id' => null,
            'relationship_type' => 'adopted',
            'lineage_order' => 1,
            'child_order' => null,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $childResponse->json('data.user_id'),
            'legacy_family_tree_id' => $childNit,
            'family_tree_id' => $childFamilyTreeId,
            'parent_marriage_id' => null,
            'child_order' => null,
        ]);

        $this->patchJson('/api/parent-child-relations/'.$relationId, [
            'marriage_id' => $marriageResponse->json('data.marriage_id'),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('relationship_type');
    }

    public function test_adopted_child_can_be_explicitly_linked_to_a_marriage(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
        ]);
        $marriage = $this->createMarriageFixture(
            $parent,
            $this->externalSpouse('Pasangan Adoption Couple'),
            1
        );
        $this->authenticateAs($parent);

        $response = $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'relationship_type' => 'adopted',
            'marriage_id' => $marriage->marriage_id,
            'full_name' => 'Anak Adopsi Couple',
        ])
            ->assertCreated()
            ->assertJsonPath('data.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.relationship_type', 'adopted')
            ->assertJsonPath('data.lineage_order', 1)
            ->assertJsonPath('data.child_order', 1)
            ->assertJsonPath('data.nit', '1.1')
            ->assertJsonPath('data.family_tree_id', '1.1.1');

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonPath('data.marriages.0.children.0.user_id', $response->json('data.user_id'))
            ->assertJsonPath('data.marriages.0.children.0.relationship_type', 'adopted')
            ->assertJsonPath('data.adopted_children', []);
    }

    public function test_next_nit_uses_maximum_lineage_across_marriage_and_adoption_branches(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
        ]);
        $marriage = $this->createMarriageFixture($parent, $this->externalSpouse('Pasangan'), 1);
        $biological = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
        ]);
        $this->createParentChildRelationFixture(
            $parent,
            $biological,
            $marriage,
            1,
            ParentChildRelationshipType::BIOLOGICAL,
            1
        );
        $adopted = $this->createPersonFixture([
            'family_tree_id' => '1.a.4',
            'legacy_family_tree_id' => '1.4',
            'level' => 2,
        ]);
        $this->createParentChildRelationFixture(
            $parent,
            $adopted,
            null,
            null,
            ParentChildRelationshipType::ADOPTED,
            4
        );
        $this->authenticateAs($parent);

        $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'relationship_type' => 'adopted',
            'full_name' => 'Lineage Lima',
        ])
            ->assertCreated()
            ->assertJsonPath('data.lineage_order', 5)
            ->assertJsonPath('data.nit', '1.5')
            ->assertJsonPath('data.family_tree_id', '1.a.5');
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
}
