<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyMutationApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_biological_child_requires_an_explicit_marriage(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => 'NIT-PARENT',
            'level' => 2,
        ]);
        $this->createMarriageFixture($parent, $this->externalSpouse('Pasangan Pertama'), 1);
        $this->createMarriageFixture($parent, $this->externalSpouse('Pasangan Kedua'), 2);
        $this->authenticateAs($parent);

        $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'relationship_type' => 'biological',
            'full_name' => 'Anak Tanpa Konteks Pernikahan',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('marriage_id');

        $this->assertDatabaseMissing('users', [
            'full_name' => 'Anak Tanpa Konteks Pernikahan',
        ]);
    }

    public function test_add_child_persists_explicit_relation_and_backend_generated_structure(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
        ]);
        $marriage = $this->createMarriageFixture($parent, $this->externalSpouse('Pasangan Parent'), 1);
        $this->authenticateAs($parent);

        $response = $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'relationship_type' => 'biological',
            'marriage_id' => $marriage->marriage_id,
            'full_name' => 'Fixture Grandchild',
            'address' => 'Alamat Fixture Mutation',
            'birth_year' => '1907',
        ])
            ->assertCreated()
            ->assertJsonPath('data.family_tree_id', '1.1.1.1.1')
            ->assertJsonPath('data.nit', '1.1.1')
            ->assertJsonPath('data.relationship_type', 'biological')
            ->assertJsonPath('data.lineage_order', 1)
            ->assertJsonPath('data.child_order', 1)
            ->assertJsonPath('data.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.level', 3);

        $childId = (int) $response->json('data.user_id');
        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $parent->user_id,
            'child_id' => $childId,
            'marriage_id' => $marriage->marriage_id,
            'relationship_type' => 'biological',
            'lineage_order' => 1,
            'child_order' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $childId,
            'family_tree_id' => '1.1.1.1.1',
            'legacy_family_tree_id' => '1.1.1',
            'parent_id' => $parent->user_id,
            'parent_marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
            'level' => 3,
            'is_family_member' => 1,
        ]);
    }

    public function test_child_of_second_root_marriage_gets_collision_safe_id(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
        ]);
        $this->createMarriageFixture($root, $this->externalSpouse('Pasangan Pertama'), 1);
        $secondMarriage = $this->createMarriageFixture($root, $this->externalSpouse('Pasangan Kedua'), 2);
        $this->authenticateAs($root);

        $response = $this->postJson('/api/family-members/'.$root->user_id.'/children', [
            'relationship_type' => 'biological',
            'marriage_id' => $secondMarriage->marriage_id,
            'full_name' => 'Anak Pertama Pernikahan Kedua',
        ])
            ->assertCreated()
            ->assertJsonPath('data.family_tree_id', '1.2.1')
            ->assertJsonPath('data.nit', '1.1')
            ->assertJsonPath('data.lineage_order', 1)
            ->assertJsonPath('data.level', 2);

        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $root->user_id,
            'child_id' => $response->json('data.user_id'),
            'marriage_id' => $secondMarriage->marriage_id,
            'relationship_type' => 'biological',
            'lineage_order' => 1,
            'child_order' => 1,
        ]);
    }

    public function test_create_child_rejects_client_generated_identifiers(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
        ]);
        $marriage = $this->createMarriageFixture($parent, $this->externalSpouse('Pasangan'), 1);
        $this->authenticateAs($parent);

        $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'relationship_type' => 'biological',
            'marriage_id' => $marriage->marriage_id,
            'nit' => 'CLIENT-MUST-NOT-CREATE-THIS',
            'family_tree_id' => 'CLIENT-ID',
            'full_name' => 'Tidak Jadi Dibuat',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nit', 'family_tree_id']);

        $this->assertDatabaseMissing('users', ['full_name' => 'Tidak Jadi Dibuat']);
    }

    public function test_nested_marriage_create_generates_order_and_external_spouse_id(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => 'NIT-MEMBER',
            'level' => 2,
        ]);
        $this->authenticateAs($member);

        $response = $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse' => [
                'full_name' => 'Pasangan Eksternal',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.member_id', $member->user_id)
            ->assertJsonPath('data.marriage_order', 1)
            ->assertJsonPath('data.spouse.family_tree_id', '1.1.0.1')
            ->assertJsonPath('data.spouse.nit', null)
            ->assertJsonPath('data.spouse.address', null)
            ->assertJsonPath('data.spouse.level', 2);

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $response->json('data.marriage_id'),
            'member_id' => $member->user_id,
            'marriage_order' => 1,
        ]);
    }

    public function test_marriage_create_rejects_actor_id_and_any_client_supplied_spouse_id(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-ROOT-ONE',
        ]);
        $otherCoreMember = $this->createPersonFixture([
            'family_tree_id' => '2',
            'legacy_family_tree_id' => 'NIT-ROOT-TWO',
        ]);
        $orphanExternalSpouse = $this->externalSpouse('Record eksternal tidak boleh diambil alih');
        $this->authenticateAs($member);

        $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'member_role' => 'husband',
            'member_id' => $otherCoreMember->user_id,
            'spouse' => ['full_name' => 'Tidak Dibuat'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_id');

        $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse_id' => $otherCoreMember->user_id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse_id');

        $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse_id' => $orphanExternalSpouse->user_id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse_id');

        $this->assertDatabaseCount('marriages', 0);
    }

    public function test_profile_change_marks_source_data_as_user_input_and_unverified(): void
    {
        $person = $this->createPersonFixture([
            'source' => 'pdf',
            'source_page' => '35',
            'verification_status' => 'verified',
        ]);
        $this->authenticateAs($person);

        $this->patchJson('/api/profile', [
            'address' => 'Alamat hasil koreksi pengguna',
        ])->assertOk();

        $this->assertDatabaseHas('users', [
            'user_id' => $person->user_id,
            'address' => 'Alamat hasil koreksi pengguna',
            'source' => 'user_input',
            'source_page' => '35',
            'verification_status' => 'unverified',
        ]);
    }

    public function test_marriage_with_children_cannot_be_deleted(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-PARENT-WITH-CHILD',
        ]);
        $marriage = $this->createMarriageFixture($parent, $this->externalSpouse('Pasangan Parent'), 1);
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => 'NIT-CHILD',
            'level' => 2,
        ]);
        $this->createParentChildRelationFixture($parent, $child, $marriage, 1);
        $this->authenticateAs($parent);

        $this->deleteJson('/api/marriages/'.$marriage->marriage_id)
            ->assertConflict();

        $this->assertDatabaseHas('marriages', ['marriage_id' => $marriage->marriage_id]);
        $this->assertDatabaseHas('parent_child_relations', [
            'marriage_id' => $marriage->marriage_id,
            'child_id' => $child->user_id,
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
}
