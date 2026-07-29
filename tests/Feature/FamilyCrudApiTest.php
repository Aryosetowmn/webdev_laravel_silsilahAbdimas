<?php

namespace Tests\Feature;

use App\Models\FamilyNitAlias;
use App\Models\Marriage;
use App\Models\ParentChildRelation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyCrudApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_family_list_show_and_update_are_scoped_to_the_authenticated_family(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '7',
            'legacy_family_tree_id' => 'NIT-ROOT-7',
            'full_name' => 'ROOT TUJUH',
            'address' => 'Alamat Awal',
            'birth_year' => '1950',
        ]);
        $marriage = $this->createMarriageFixture(
            $root,
            $this->externalSpouse('7.0.1', 'PASANGAN ROOT TUJUH', 1),
            1
        );
        $child = $this->createPersonFixture([
            'family_tree_id' => '7.1.1',
            'legacy_family_tree_id' => 'NIT-CHILD-7',
            'level' => 2,
            'full_name' => 'ANAK ROOT TUJUH',
        ]);
        $this->createParentChildRelationFixture($root, $child, $marriage, 1);
        FamilyNitAlias::create([
            'user_id' => $root->user_id,
            'nit' => 'NIT-ROOT-7-ALIAS',
            'source_page' => 'fixture-alias',
            'source' => 'fixture',
            'verification_status' => 'verified',
        ]);
        $this->authenticateAs($child);

        $this->getJson('/api/family-members?keyword=ROOT%20TUJUH&per_page=10')
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $root->user_id)
            ->assertJsonPath('data.0.family_tree_id', '7')
            ->assertJsonPath('meta.authenticated_member_id', $child->user_id)
            ->assertJsonPath('meta.family_root_id', $root->user_id)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 10)
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/family-members?keyword=NIT-ROOT-7-ALIAS&per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $root->user_id)
            ->assertJsonPath('data.0.nit', 'NIT-ROOT-7');

        $this->getJson('/api/family-members/'.$root->user_id)
            ->assertOk()
            ->assertJsonPath('data.user_id', $root->user_id)
            ->assertJsonPath('data.family_tree_id', '7')
            ->assertJsonPath('data.nit', 'NIT-ROOT-7')
            ->assertJsonPath('data.full_name', 'ROOT TUJUH');

        $this->patchJson('/api/family-members/'.$root->user_id, [
            'nit' => 'NIT-ROOT-7-REVISI',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nit');

        $this->patchJson('/api/family-members/'.$root->user_id, [
            'full_name' => 'ROOT TUJUH REVISI',
            'address' => 'Alamat Revisi',
        ])
            ->assertOk()
            ->assertJsonPath('data.user_id', $root->user_id)
            ->assertJsonPath('data.family_tree_id', '7')
            ->assertJsonPath('data.nit', 'NIT-ROOT-7')
            ->assertJsonPath('data.full_name', 'ROOT TUJUH REVISI')
            ->assertJsonPath('data.source', 'user_input')
            ->assertJsonPath('data.verification_status', 'unverified');

        $this->assertDatabaseHas('users', [
            'user_id' => $root->user_id,
            'family_tree_id' => '7',
            'legacy_family_tree_id' => 'NIT-ROOT-7',
            'full_name' => 'ROOT TUJUH REVISI',
            'address' => 'Alamat Revisi',
            'level' => 1,
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);
    }

    public function test_leaf_delete_requires_confirmation_and_compacts_sibling_ids(): void
    {
        $parent = $this->root('1', 'ROOT DENGAN DUA ANAK');
        $spouse = $this->externalSpouse('1.0.1', 'PASANGAN ROOT', 1);
        $marriage = $this->createMarriageFixture($parent, $spouse, 1);
        $this->authenticateAs($parent);

        $first = $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'marriage_id' => $marriage->marriage_id,
            'relationship_type' => 'biological',
            'full_name' => 'ANAK PERTAMA',
        ])
            ->assertCreated()
            ->assertJsonPath('data.family_tree_id', '1.1.1')
            ->assertJsonPath('data.nit', 'NIT-1.1')
            ->assertJsonPath('data.level', 2);

        $second = $this->postJson('/api/family-members/'.$parent->user_id.'/children', [
            'marriage_id' => $marriage->marriage_id,
            'relationship_type' => 'biological',
            'full_name' => 'ANAK KEDUA',
        ])
            ->assertCreated()
            ->assertJsonPath('data.family_tree_id', '1.1.2')
            ->assertJsonPath('data.nit', 'NIT-1.2')
            ->assertJsonPath('data.level', 2);

        $firstId = (int) $first->json('data.user_id');
        $secondId = (int) $second->json('data.user_id');
        $firstTokenId = User::findOrFail($firstId)
            ->createToken('leaf-device')
            ->accessToken
            ->getKey();

        $this->deleteJson('/api/family-members/'.$firstId)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('confirm');
        $this->assertDatabaseHas('users', ['user_id' => $firstId]);

        $this->deleteJson('/api/family-members/'.$firstId.'?confirm=true')
            ->assertOk();

        $this->assertDatabaseMissing('users', ['user_id' => $firstId]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $firstTokenId]);
        $this->assertDatabaseMissing('parent_child_relations', ['child_id' => $firstId]);
        $this->assertDatabaseHas('users', [
            'user_id' => $secondId,
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => 'NIT-1.2',
            'parent_id' => $parent->user_id,
            'parent_marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
            'level' => 2,
        ]);
        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $parent->user_id,
            'child_id' => $secondId,
            'marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
            'lineage_order' => 2,
        ]);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonCount(1, 'data.marriages.0.children')
            ->assertJsonPath('data.marriages.0.children.0.user_id', $secondId)
            ->assertJsonPath('data.marriages.0.children.0.family_tree_id', '1.1.1')
            ->assertJsonPath('data.marriages.0.children.0.nit', 'NIT-1.2')
            ->assertJsonPath('data.marriages.0.children.0.child_order', 1);
    }

    public function test_delete_refuses_members_that_still_have_a_marriage_or_descendants(): void
    {
        $memberWithMarriage = $this->root('1', 'ROOT DENGAN PERNIKAHAN');
        $marriageOnly = $this->createMarriageFixture(
            $memberWithMarriage,
            $this->externalSpouse('1.0.1', 'PASANGAN TANPA ANAK', 1),
            1
        );
        $this->authenticateAs($memberWithMarriage);

        $this->deleteJson('/api/family-members/'.$memberWithMarriage->user_id.'?confirm=true')
            ->assertConflict();
        $this->assertDatabaseHas('users', ['user_id' => $memberWithMarriage->user_id]);
        $this->assertDatabaseHas('marriages', ['marriage_id' => $marriageOnly->marriage_id]);

        $memberWithDescendant = $this->root('2', 'ROOT DENGAN KETURUNAN');
        $descendantMarriage = $this->createMarriageFixture(
            $memberWithDescendant,
            $this->externalSpouse('2.0.1', 'PASANGAN DENGAN ANAK', 1),
            1
        );
        $child = $this->createPersonFixture([
            'family_tree_id' => '2.1.1',
            'legacy_family_tree_id' => 'NIT-2.1',
            'level' => 2,
            'full_name' => 'KETURUNAN ROOT DUA',
        ]);
        $this->createParentChildRelationFixture($memberWithDescendant, $child, $descendantMarriage, 1);
        $this->authenticateAs($memberWithDescendant);

        $this->deleteJson('/api/family-members/'.$memberWithDescendant->user_id.'?confirm=true')
            ->assertConflict();
        $this->assertDatabaseHas('users', ['user_id' => $memberWithDescendant->user_id]);
        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $memberWithDescendant->user_id,
            'child_id' => $child->user_id,
        ]);
    }

    public function test_delete_child_member_succeeds_and_normalizes_graph(): void
    {
        $root = $this->root('1', 'ROOT PARENT');
        $marriage = $this->createMarriageFixture(
            $root,
            $this->externalSpouse('1.0.1', 'PASANGAN ROOT', 1),
            1
        );
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => 'NIT-ANAK-DELETE',
            'parent_id' => $root->user_id,
            'parent_marriage_id' => $marriage->marriage_id,
            'level' => 2,
            'full_name' => 'ANAK UNTUK DIHAPUS',
        ]);
        $relation = $this->createParentChildRelationFixture($root, $child, $marriage, 1);

        $this->authenticateAs($root);

        $this->deleteJson('/api/family-members/'.$child->user_id.'?confirm=true')
            ->assertOk()
            ->assertJsonPath('message', 'Anggota keluarga berhasil dihapus');

        $this->assertDatabaseMissing('users', ['user_id' => $child->user_id]);
        $this->assertDatabaseMissing('parent_child_relations', ['id' => $relation->id]);
    }

    public function test_marriage_list_and_show_use_the_canonical_resource_contract(): void
    {
        $member = $this->root('1', 'ROOT UNTUK DETAIL PERNIKAHAN');
        $spouse = $this->externalSpouse('1.0.1', 'PASANGAN DETAIL', 1);
        $marriage = $this->createMarriageFixture($member, $spouse, 1);
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => 'NIT-ANAK-DETAIL',
            'level' => 2,
            'full_name' => 'ANAK DETAIL',
        ]);
        $this->createParentChildRelationFixture($member, $child, $marriage, 1);
        $this->authenticateAs($member);

        $this->getJson('/api/family-members/'.$member->user_id.'/marriages')
            ->assertOk()
            ->assertJsonPath('data.0.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.0.member_id', $member->user_id)
            ->assertJsonPath('data.0.marriage_order', 1)
            ->assertJsonPath('data.0.spouse.user_id', $spouse->user_id);

        $this->getJson('/api/marriages/'.$marriage->marriage_id)
            ->assertOk()
            ->assertJsonPath('data.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.member_id', $member->user_id)
            ->assertJsonPath('data.marriage_order', 1)
            ->assertJsonPath('data.spouse.user_id', $spouse->user_id)
            ->assertJsonPath('data.spouse.family_tree_id', '1.0.1')
            ->assertJsonPath('data.children.0.user_id', $child->user_id)
            ->assertJsonPath('data.children.0.relationship_type', 'biological')
            ->assertJsonPath('data.children.0.lineage_order', 1)
            ->assertJsonPath('data.children.0.child_order', 1);
    }

    public function test_unknown_marriage_can_be_updated_with_an_inline_spouse(): void
    {
        $member = $this->root('1', 'ROOT DENGAN PASANGAN BELUM DIKETAHUI');
        $marriage = Marriage::create([
            'member_id' => $member->user_id,
            'spouse_id' => null,
            'marriage_order' => 1,
            'source' => 'legacy_unresolved',
            'verification_status' => 'needs_review',
        ]);
        $this->authenticateAs($member);

        $orphanExternalSpouse = $this->externalSpouse(
            'orphan-external-spouse',
            'RECORD EKSTERNAL TIDAK BOLEH DIAMBIL ALIH',
            1
        );
        $this->patchJson('/api/marriages/'.$marriage->marriage_id, [
            'spouse_id' => $orphanExternalSpouse->user_id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse_id');
        $this->assertNull($marriage->fresh()->spouse_id);

        $this->patchJson('/api/marriages/'.$marriage->marriage_id, [
            'spouse' => [
                'full_name' => 'TIDAK BOLEH DIBUAT',
                'family_tree_id' => 'client-controlled-id',
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse');
        $this->assertNull($marriage->fresh()->spouse_id);

        $response = $this->patchJson('/api/marriages/'.$marriage->marriage_id, [
            'member_role' => 'husband',
            'spouse' => [
                'full_name' => 'PASANGAN HASIL VERIFIKASI',
                'address' => 'Alamat Pasangan',
                'birth_year' => '1955',
            ],
        ])
            ->assertOk()
            ->assertJsonPath('data.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.marriage_order', 1)
            ->assertJsonPath('data.member_role', 'husband')
            ->assertJsonPath('data.spouse_role', 'wife')
            ->assertJsonPath('data.is_role_classified', true)
            ->assertJsonPath('data.spouse.family_tree_id', '1.0.1')
            ->assertJsonPath('data.spouse.level', 1)
            ->assertJsonPath('data.spouse.full_name', 'PASANGAN HASIL VERIFIKASI')
            ->assertJsonPath('data.spouse.address', 'Alamat Pasangan')
            ->assertJsonPath('data.spouse.birth_year', '1955');

        $spouseId = (int) $response->json('data.spouse.user_id');

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $marriage->marriage_id,
            'member_id' => $member->user_id,
            'spouse_id' => $spouseId,
            'member_role' => 'husband',
            'spouse_role' => 'wife',
            'marriage_order' => 1,
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $spouseId,
            'family_tree_id' => '1.0.1',
            'level' => 1,
            'is_family_member' => 0,
            'full_name' => 'PASANGAN HASIL VERIFIKASI',
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);
    }

    public function test_deleting_first_childless_marriage_compacts_remaining_order_and_spouse_id(): void
    {
        $member = $this->root('1', 'ROOT DENGAN DUA PERNIKAHAN');
        $firstSpouse = $this->externalSpouse('1.0.1', 'PASANGAN PERTAMA', 1);
        $secondSpouse = $this->externalSpouse('1.0.2', 'PASANGAN KEDUA', 1);
        $firstMarriage = $this->createMarriageFixture($member, $firstSpouse, 1);
        $secondMarriage = $this->createMarriageFixture($member, $secondSpouse, 2);
        $this->authenticateAs($member);

        $this->deleteJson('/api/marriages/'.$firstMarriage->marriage_id)
            ->assertOk();

        $this->assertDatabaseMissing('marriages', [
            'marriage_id' => $firstMarriage->marriage_id,
        ]);
        $this->assertDatabaseMissing('users', [
            'user_id' => $firstSpouse->user_id,
        ]);
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $secondMarriage->marriage_id,
            'member_id' => $member->user_id,
            'spouse_id' => $secondSpouse->user_id,
            'marriage_order' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $secondSpouse->user_id,
            'family_tree_id' => '1.0.1',
            'level' => 1,
        ]);

        $this->getJson('/api/marriages/'.$secondMarriage->marriage_id)
            ->assertOk()
            ->assertJsonPath('data.marriage_order', 1)
            ->assertJsonPath('data.spouse.user_id', $secondSpouse->user_id)
            ->assertJsonPath('data.spouse.family_tree_id', '1.0.1');
    }

    public function test_runtime_normalization_does_not_read_or_rewrite_an_unrelated_invalid_family(): void
    {
        $parent = $this->root('1', 'ROOT VALID');
        $marriage = $this->createMarriageFixture(
            $parent,
            $this->externalSpouse('1.0.1', 'PASANGAN VALID', 1),
            1
        );
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => 'NIT-1.1',
            'level' => 2,
            'full_name' => 'LEAF VALID',
        ]);
        $this->createParentChildRelationFixture($parent, $child, $marriage, 1);

        $unrelatedParent = $this->root('9', 'ROOT LEGACY BELUM DIKURASI');
        $unrelatedMarriage = $this->createMarriageFixture(
            $unrelatedParent,
            $this->externalSpouse('9.0.1', 'PASANGAN LEGACY', 1),
            1
        );
        $unrelatedChild = $this->createPersonFixture([
            'family_tree_id' => 'legacy-unrelated-child',
            'legacy_family_tree_id' => 'NIT-9.1',
            'level' => 2,
            'full_name' => 'CHILD LEGACY',
        ]);
        $unrelatedRelation = ParentChildRelation::create([
            'parent_id' => $unrelatedParent->user_id,
            'child_id' => $unrelatedChild->user_id,
            'marriage_id' => $unrelatedMarriage->marriage_id,
            'relationship_type' => null,
            'lineage_order' => 1,
            'child_order' => 1,
            'verification_status' => 'needs_review',
        ]);

        $this->authenticateAs($parent);

        $this->deleteJson('/api/family-members/'.$child->user_id, ['confirm' => true])
            ->assertOk();

        $this->assertDatabaseMissing('users', ['user_id' => $child->user_id]);
        $this->assertDatabaseHas('users', [
            'user_id' => $unrelatedChild->user_id,
            'family_tree_id' => 'legacy-unrelated-child',
            'legacy_family_tree_id' => 'NIT-9.1',
        ]);
        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $unrelatedRelation->id,
            'relationship_type' => null,
            'verification_status' => 'needs_review',
        ]);
    }

    private function root(string $familyTreeId, string $name)
    {
        return $this->createPersonFixture([
            'family_tree_id' => $familyTreeId,
            'legacy_family_tree_id' => 'NIT-'.$familyTreeId,
            'level' => 1,
            'is_family_member' => true,
            'full_name' => $name,
        ]);
    }

    private function externalSpouse(string $familyTreeId, string $name, int $level)
    {
        return $this->createPersonFixture([
            'family_tree_id' => $familyTreeId,
            'legacy_family_tree_id' => null,
            'level' => $level,
            'is_family_member' => false,
            'full_name' => $name,
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);
    }
}
