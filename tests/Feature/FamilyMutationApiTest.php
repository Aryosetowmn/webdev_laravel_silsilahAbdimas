<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyMutationApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_create_root_keeps_technical_id_separate_from_nit(): void
    {
        $this->postJson('/api/users', [
            'family_tree_id' => '7',
            'nit' => 'NIT-PDF-ROOT-7',
            'full_name' => 'ROOT BARU TERKURASI',
        ])
            ->assertCreated()
            ->assertJsonPath('data.family_tree_id', '7')
            ->assertJsonPath('data.nit', 'NIT-PDF-ROOT-7');

        $this->assertDatabaseHas('users', [
            'family_tree_id' => '7',
            'legacy_family_tree_id' => 'NIT-PDF-ROOT-7',
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);

        $this->postJson('/api/users', [
            'nit' => 'NIT-TANPA-ID-TEKNIS',
            'full_name' => 'ROOT TANPA ID TEKNIS',
        ])->assertJsonValidationErrors('family_tree_id');

        $this->postJson('/api/users', [
            'family_tree_id' => '1.1.0.1',
            'nit' => 'NIT-DENGAN-ID-NON-ROOT',
            'full_name' => 'ROOT DENGAN FORMAT TURUNAN',
        ])->assertJsonValidationErrors('family_tree_id');
    }

    public function test_add_child_requires_explicit_marriage_context_when_parent_has_multiple_marriages(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
            'full_name' => 'Fixture First Child',
        ]);
        $this->createMarriageFixture($parent, $this->externalSpouse('Fixture Child Spouse'), 1);
        $this->createMarriageFixture($parent, $this->externalSpouse('PASANGAN KEDUA'), 2);

        $this->postJson('/api/users/add-child', [
            'parent_id' => $parent->user_id,
            'full_name' => 'ANAK TANPA KONTEKS PERNIKAHAN',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('marriage_id');

        $this->assertDatabaseMissing('users', [
            'full_name' => 'ANAK TANPA KONTEKS PERNIKAHAN',
        ]);
    }

    public function test_add_child_persists_explicit_relation_generated_id_level_and_compatibility_cache(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
            'full_name' => 'Fixture First Child',
        ]);
        $marriage = $this->createMarriageFixture($parent, $this->externalSpouse('Fixture Child Spouse'), 1);

        $response = $this->postJson('/api/users/add-child', [
            'parent_id' => $parent->user_id,
            'marriage_id' => $marriage->marriage_id,
            'nit' => 'FIXTURE-NIT-CHILD-001',
            'full_name' => 'Fixture Grandchild',
            'address' => 'Alamat Fixture Mutation',
            'birth_year' => '1907',
        ])
            ->assertCreated()
            ->assertJsonPath('data.family_tree_id', '1.1.1.1')
            ->assertJsonPath('data.nit', 'FIXTURE-NIT-CHILD-001')
            ->assertJsonPath('data.level', 3);

        $childId = $response->json('data.user_id');

        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $parent->user_id,
            'child_id' => $childId,
            'marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $childId,
            'family_tree_id' => '1.1.1.1',
            'legacy_family_tree_id' => 'FIXTURE-NIT-CHILD-001',
            'parent_id' => $parent->user_id,
            'parent_marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
            'level' => 3,
            'is_family_member' => 1,
        ]);
    }

    public function test_add_child_to_second_root_marriage_uses_collision_safe_id(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'Fixture Root',
        ]);
        $this->createMarriageFixture($root, $this->externalSpouse('Fixture Root Spouse'), 1);
        $secondMarriage = $this->createMarriageFixture($root, $this->externalSpouse('PASANGAN KEDUA'), 2);

        $response = $this->postJson('/api/users/add-child', [
            'parent_id' => $root->user_id,
            'marriage_id' => $secondMarriage->marriage_id,
            'full_name' => 'ANAK PERTAMA PERNIKAHAN KEDUA',
        ])
            ->assertCreated()
            ->assertJsonPath('data.family_tree_id', '1.2.1')
            ->assertJsonPath('data.level', 2);

        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $root->user_id,
            'child_id' => $response->json('data.user_id'),
            'marriage_id' => $secondMarriage->marriage_id,
            'child_order' => 1,
        ]);
    }

    public function test_add_marriage_rejects_self_as_spouse(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'full_name' => 'Fixture Root',
        ]);

        $this->postJson('/api/marriages', [
            'member_id' => $member->user_id,
            'spouse_id' => $member->user_id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse_id');

        $this->assertDatabaseCount('marriages', 0);
    }

    public function test_add_marriage_rejects_another_core_family_member_as_spouse(): void
    {
        $rootMember = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'full_name' => 'Fixture Root',
        ]);
        $secondRoot = $this->createPersonFixture([
            'family_tree_id' => '3',
            'legacy_family_tree_id' => '3',
            'full_name' => 'Fixture Second Root',
            'is_family_member' => true,
        ]);

        $this->postJson('/api/marriages', [
            'member_id' => $rootMember->user_id,
            'spouse_id' => $secondRoot->user_id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse_id');

        $this->assertDatabaseCount('marriages', 0);
    }

    public function test_add_marriage_still_rejects_siblings_when_family_member_override_is_explicit(): void
    {
        $parent = $this->createPersonFixture(['family_tree_id' => '1', 'legacy_family_tree_id' => '1']);
        $parentMarriage = $this->createMarriageFixture($parent, $this->externalSpouse('Fixture Root Spouse'), 1);
        $firstChild = $this->createPersonFixture(['family_tree_id' => '1.1', 'legacy_family_tree_id' => '1.1', 'level' => 2]);
        $secondChild = $this->createPersonFixture(['family_tree_id' => '1.2', 'legacy_family_tree_id' => '1.2', 'level' => 2]);
        $this->createParentChildRelationFixture($parent, $firstChild, $parentMarriage, 1);
        $this->createParentChildRelationFixture($parent, $secondChild, $parentMarriage, 2);

        $this->postJson('/api/marriages', [
            'member_id' => $firstChild->user_id,
            'spouse_id' => $secondChild->user_id,
            'allow_family_member_spouse' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse_id');
    }

    public function test_family_member_override_cannot_pair_two_bani_roots(): void
    {
        $rootMember = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'Fixture Root',
        ]);
        $secondRoot = $this->createPersonFixture([
            'family_tree_id' => '3',
            'legacy_family_tree_id' => '3',
            'level' => 1,
            'full_name' => 'Fixture Second Root',
        ]);

        $this->postJson('/api/marriages', [
            'member_id' => $rootMember->user_id,
            'spouse_id' => $secondRoot->user_id,
            'allow_family_member_spouse' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse_id');
    }

    public function test_add_marriage_rejects_ancestor_descendant_relationships(): void
    {
        $parent = $this->createPersonFixture(['family_tree_id' => '1', 'legacy_family_tree_id' => '1']);
        $parentMarriage = $this->createMarriageFixture($parent, $this->externalSpouse('Fixture Root Spouse'), 1);
        $child = $this->createPersonFixture(['family_tree_id' => '1.1', 'legacy_family_tree_id' => '1.1', 'level' => 2]);
        $this->createParentChildRelationFixture($parent, $child, $parentMarriage, 1);

        $this->postJson('/api/marriages', [
            'member_id' => $parent->user_id,
            'spouse_id' => $child->user_id,
            'allow_family_member_spouse' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse_id');
    }

    public function test_manual_profile_change_marks_pdf_data_as_user_input_and_unverified(): void
    {
        $person = $this->createPersonFixture([
            'source' => 'pdf',
            'source_page' => '35',
            'verification_status' => 'verified',
        ]);

        $this->postJson('/api/user/update/'.$person->user_id, [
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
        $parent = $this->createPersonFixture(['family_tree_id' => '1', 'legacy_family_tree_id' => '1']);
        $marriage = $this->createMarriageFixture($parent, $this->externalSpouse('Fixture Root Spouse'), 1);
        $child = $this->createPersonFixture(['family_tree_id' => '1.1', 'legacy_family_tree_id' => '1.1', 'level' => 2]);
        $this->createParentChildRelationFixture($parent, $child, $marriage, 1);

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
