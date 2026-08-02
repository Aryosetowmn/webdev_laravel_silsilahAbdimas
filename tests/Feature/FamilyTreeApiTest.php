<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyTreeApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_tree_contract_groups_children_inside_their_parents_marriage(): void
    {
        $rootMember = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'Fixture Root',
            'address' => 'Alamat Fixture Cabang A',
        ]);
        $rootSpouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'level' => 1,
            'is_family_member' => false,
            'full_name' => 'Fixture Root Spouse',
            'address' => 'Alamat Fixture Cabang A',
        ]);
        $rootMarriage = $this->createMarriageFixture($rootMember, $rootSpouse, 1);

        $firstChild = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
            'full_name' => 'Fixture First Child',
            'address' => 'Alamat Fixture Cabang B',
        ]);
        $firstChildRelation = $this->createParentChildRelationFixture(
            $rootMember,
            $firstChild,
            $rootMarriage,
            1,
            lineageOrder: 1
        );

        $firstChildSpouse = $this->createPersonFixture([
            'family_tree_id' => '1.1.1.0.1',
            'legacy_family_tree_id' => null,
            'level' => 2,
            'is_family_member' => false,
            'full_name' => 'Fixture Child Spouse',
            'address' => 'Alamat Fixture Cabang B',
        ]);
        $firstChildMarriage = $this->createMarriageFixture($firstChild, $firstChildSpouse, 1);

        $grandchild = $this->createPersonFixture([
            'family_tree_id' => '1.1.1.1.1',
            'legacy_family_tree_id' => '1.1.1',
            'level' => 3,
            'full_name' => 'Fixture Grandchild',
            'address' => 'Alamat Fixture Cabang B',
            'birth_year' => '1907',
        ]);
        $grandchildRelation = $this->createParentChildRelationFixture(
            $firstChild,
            $grandchild,
            $firstChildMarriage,
            1,
            lineageOrder: 1
        );

        $this->authenticateAs($rootMember);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertExactJson([
                'message' => 'Silsilah berdasarkan anggota yang sedang login',
                'data' => [
                    'user_id' => $rootMember->user_id,
                    'nit' => '1',
                    'family_tree_id' => '1',
                    'level' => 1,
                    'full_name' => 'Fixture Root',
                    'gender' => null,
                    'address' => 'Alamat Fixture Cabang A',
                    'birth_year' => null,
                    'avatar' => null,
                    'avatar_url' => null,
                    'marriages' => [[
                        'marriage_id' => $rootMarriage->marriage_id,
                        'marriage_order' => 1,
                        'status' => 'married',
                        'member_role' => null,
                        'spouse_role' => null,
                        'is_role_classified' => false,
                        'family_head_position' => null,
                        'family_head_user_id' => null,
                        'spouse' => [
                            'user_id' => $rootSpouse->user_id,
                            'nit' => null,
                            'family_tree_id' => '1.0.1',
                            'level' => 1,
                            'full_name' => 'Fixture Root Spouse',
                            'gender' => null,
                            'address' => 'Alamat Fixture Cabang A',
                            'birth_year' => null,
                            'avatar' => null,
                            'avatar_url' => null,
                        ],
                        'children' => [[
                            'relation_id' => $firstChildRelation->id,
                            'parent_id' => $rootMember->user_id,
                            'child_id' => $firstChild->user_id,
                            'marriage_id' => $rootMarriage->marriage_id,
                            'relationship_type' => 'biological',
                            'lineage_order' => 1,
                            'child_order' => 1,
                            'user_id' => $firstChild->user_id,
                            'nit' => '1.1',
                            'family_tree_id' => '1.1.1',
                            'level' => 2,
                            'full_name' => 'Fixture First Child',
                            'gender' => null,
                            'address' => 'Alamat Fixture Cabang B',
                            'birth_year' => null,
                            'avatar' => null,
                            'avatar_url' => null,
                            'marriages' => [[
                                'marriage_id' => $firstChildMarriage->marriage_id,
                                'marriage_order' => 1,
                                'status' => 'married',
                                'member_role' => null,
                                'spouse_role' => null,
                                'is_role_classified' => false,
                                'family_head_position' => null,
                                'family_head_user_id' => null,
                                'spouse' => [
                                    'user_id' => $firstChildSpouse->user_id,
                                    'nit' => null,
                                    'family_tree_id' => '1.1.1.0.1',
                                    'level' => 2,
                                    'full_name' => 'Fixture Child Spouse',
                                    'gender' => null,
                                    'address' => 'Alamat Fixture Cabang B',
                                    'birth_year' => null,
                                    'avatar' => null,
                                    'avatar_url' => null,
                                ],
                                'children' => [[
                                    'relation_id' => $grandchildRelation->id,
                                    'parent_id' => $firstChild->user_id,
                                    'child_id' => $grandchild->user_id,
                                    'marriage_id' => $firstChildMarriage->marriage_id,
                                    'relationship_type' => 'biological',
                                    'lineage_order' => 1,
                                    'child_order' => 1,
                                    'user_id' => $grandchild->user_id,
                                    'nit' => '1.1.1',
                                    'family_tree_id' => '1.1.1.1.1',
                                    'level' => 3,
                                    'full_name' => 'Fixture Grandchild',
                                    'gender' => null,
                                    'address' => 'Alamat Fixture Cabang B',
                                    'birth_year' => '1907',
                                    'avatar' => null,
                                    'avatar_url' => null,
                                    'marriages' => [],
                                    'adopted_children' => [],
                                ]],
                            ]],
                            'adopted_children' => [],
                        ]],
                    ]],
                    'adopted_children' => [],
                ],
                'meta' => [
                    'authenticated_member_id' => $rootMember->user_id,
                    'subtree_root_id' => $rootMember->user_id,
                ],
            ]);

        $this->authenticateAs($firstChild);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonPath('data.user_id', $firstChild->user_id)
            ->assertJsonPath('data.marriages.0.children.0.user_id', $grandchild->user_id)
            ->assertJsonPath('meta.authenticated_member_id', $firstChild->user_id)
            ->assertJsonPath('meta.subtree_root_id', $firstChild->user_id)
            ->assertJsonMissing(['user_id' => $rootMember->user_id]);
    }

    public function test_multiple_marriages_and_children_are_grouped_and_sorted_by_explicit_orders(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '9.1',
            'legacy_family_tree_id' => '9.1',
            'level' => 2,
            'full_name' => 'AHMAD CONTOH',
            'address' => 'Alamat Contoh',
            'birth_year' => '1950',
        ]);
        $secondSpouse = $this->createExternalSpouse(
            'SITI KEDUA',
            'Alamat Contoh Dua',
            '1960',
            '9.1.0.2',
            2
        );
        $secondMarriage = $this->createMarriageFixture($member, $secondSpouse, 2);
        $firstSpouse = $this->createExternalSpouse(
            'SITI PERTAMA',
            'Alamat Contoh',
            '1955',
            '9.1.0.1',
            2
        );
        $firstMarriage = $this->createMarriageFixture($member, $firstSpouse, 1);

        $m2c2 = $this->createChild('9.1.2.2', '9.1.4', 'ANAK KEDUA DARI PASANGAN KEDUA', '1988');
        $this->createParentChildRelationFixture($member, $m2c2, $secondMarriage, 2, lineageOrder: 4);
        $m2c1 = $this->createChild('9.1.2.1', '9.1.3', 'ANAK PERTAMA DARI PASANGAN KEDUA', '1985');
        $this->createParentChildRelationFixture($member, $m2c1, $secondMarriage, 1, lineageOrder: 3);
        $m1c2 = $this->createChild('9.1.1.2', '9.1.2', 'ANAK KEDUA DARI PASANGAN PERTAMA', '1978');
        $this->createParentChildRelationFixture($member, $m1c2, $firstMarriage, 2, lineageOrder: 2);
        $m1c1 = $this->createChild('9.1.1.1', '9.1.1', 'ANAK PERTAMA DARI PASANGAN PERTAMA', '1975');
        $this->createParentChildRelationFixture($member, $m1c1, $firstMarriage, 1, lineageOrder: 1);

        $this->authenticateAs($member);

        $response = $this->getJson('/api/family-tree')->assertOk();

        $response->assertJsonPath('data.marriages.0.marriage_id', $firstMarriage->marriage_id);
        $response->assertJsonPath('data.marriages.0.marriage_order', 1);
        $response->assertJsonPath('data.marriages.0.spouse.family_tree_id', '9.1.0.1');
        $response->assertJsonPath('data.marriages.0.spouse.level', 2);
        $response->assertJsonPath('data.marriages.0.children.0.family_tree_id', '9.1.1.1');
        $response->assertJsonPath('data.marriages.0.children.0.nit', '9.1.1');
        $response->assertJsonPath('data.marriages.0.children.0.relationship_type', 'biological');
        $response->assertJsonPath('data.marriages.0.children.0.lineage_order', 1);
        $response->assertJsonPath('data.marriages.0.children.0.child_order', 1);
        $response->assertJsonPath('data.marriages.0.children.1.family_tree_id', '9.1.1.2');
        $response->assertJsonPath('data.marriages.0.children.1.child_order', 2);
        $response->assertJsonPath('data.marriages.1.marriage_id', $secondMarriage->marriage_id);
        $response->assertJsonPath('data.marriages.1.marriage_order', 2);
        $response->assertJsonPath('data.marriages.1.spouse.family_tree_id', '9.1.0.2');
        $response->assertJsonPath('data.marriages.1.spouse.level', 2);
        $response->assertJsonPath('data.marriages.1.children.0.family_tree_id', '9.1.2.1');
        $response->assertJsonPath('data.marriages.1.children.0.lineage_order', 3);
        $response->assertJsonPath('data.marriages.1.children.0.child_order', 1);
        $response->assertJsonPath('data.marriages.1.children.1.family_tree_id', '9.1.2.2');
        $response->assertJsonPath('data.marriages.1.children.1.child_order', 2);
        $response->assertJsonPath('meta.authenticated_member_id', $member->user_id);
        $response->assertJsonPath('meta.subtree_root_id', $member->user_id);
    }

    public function test_core_family_spouse_reads_the_same_marriage_and_children_from_either_side(): void
    {
        $canonicalMember = $this->createPersonFixture([
            'family_tree_id' => '3.4',
            'legacy_family_tree_id' => '3.4',
            'level' => 2,
            'full_name' => 'ANGGOTA INTI CABANG TIGA',
        ]);
        $coreSpouse = $this->createPersonFixture([
            'family_tree_id' => '6.9',
            'legacy_family_tree_id' => '6.9',
            'level' => 2,
            'full_name' => 'ANGGOTA INTI CABANG ENAM',
        ]);
        $marriage = $this->createMarriageFixture($canonicalMember, $coreSpouse, 1);
        $marriage->update([
            'member_role' => 'wife',
            'spouse_role' => 'husband',
        ]);
        $child = $this->createPersonFixture([
            'family_tree_id' => '3.4.1.1',
            'legacy_family_tree_id' => '3.4.1',
            'level' => 3,
            'full_name' => 'ANAK BERSAMA',
        ]);
        $childRelation = $this->createParentChildRelationFixture(
            $canonicalMember,
            $child,
            $marriage,
            1
        );
        $childSpouse = $this->createExternalSpouse(
            'PASANGAN ANAK BERSAMA',
            'Alamat Pasangan Anak',
            '1960',
            '3.4.1.1.0.1',
            3
        );
        $childMarriage = $this->createMarriageFixture($child, $childSpouse, 1);
        $grandchild = $this->createPersonFixture([
            'family_tree_id' => '3.4.1.1.1.1',
            'legacy_family_tree_id' => '3.4.1.1',
            'level' => 4,
            'full_name' => 'CUCU BERSAMA',
        ]);
        $this->createParentChildRelationFixture($child, $grandchild, $childMarriage, 1);

        $this->authenticateAs($canonicalMember);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonCount(1, 'data.marriages')
            ->assertJsonPath('data.marriages.0.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.marriages.0.member_role', 'wife')
            ->assertJsonPath('data.marriages.0.spouse_role', 'husband')
            ->assertJsonPath('data.marriages.0.is_role_classified', true)
            ->assertJsonPath('data.marriages.0.family_head_position', 'spouse')
            ->assertJsonPath('data.marriages.0.family_head_user_id', $coreSpouse->user_id)
            ->assertJsonPath('data.marriages.0.spouse.user_id', $coreSpouse->user_id)
            ->assertJsonPath('data.marriages.0.children.0.user_id', $child->user_id)
            ->assertJsonPath('data.marriages.0.children.0.marriages.0.children.0.user_id', $grandchild->user_id);

        $this->authenticateAs($coreSpouse);

        $this->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.user_id', $coreSpouse->user_id);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonCount(1, 'data.marriages')
            ->assertJsonPath('data.user_id', $coreSpouse->user_id)
            ->assertJsonPath('data.marriages.0.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.marriages.0.member_role', 'husband')
            ->assertJsonPath('data.marriages.0.spouse_role', 'wife')
            ->assertJsonPath('data.marriages.0.is_role_classified', true)
            ->assertJsonPath('data.marriages.0.family_head_position', 'member')
            ->assertJsonPath('data.marriages.0.family_head_user_id', $coreSpouse->user_id)
            ->assertJsonPath('data.marriages.0.spouse.user_id', $canonicalMember->user_id)
            ->assertJsonPath('data.marriages.0.children.0.user_id', $child->user_id)
            ->assertJsonPath('data.marriages.0.children.0.parent_id', $canonicalMember->user_id)
            ->assertJsonPath('data.marriages.0.children.0.relation_id', $childRelation->id)
            ->assertJsonPath('data.marriages.0.children.0.marriages.0.children.0.user_id', $grandchild->user_id);

        $this->getJson('/api/family/count')
            ->assertOk()
            ->assertJsonPath('data.root.user_id', $coreSpouse->user_id)
            ->assertJsonPath('data.total_members', 3);

        $this->getJson('/api/family-members/'.$coreSpouse->user_id.'/marriages')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.0.member_id', $coreSpouse->user_id)
            ->assertJsonPath('data.0.member.user_id', $coreSpouse->user_id)
            ->assertJsonPath('data.0.spouse.user_id', $canonicalMember->user_id)
            ->assertJsonPath('data.0.children.0.parent_id', $canonicalMember->user_id);

        $this->getJson('/api/marriages/'.$marriage->marriage_id)
            ->assertOk()
            ->assertJsonPath('data.marriage_id', $marriage->marriage_id)
            ->assertJsonPath('data.member_id', $coreSpouse->user_id)
            ->assertJsonPath('data.member.user_id', $coreSpouse->user_id)
            ->assertJsonPath('data.spouse.user_id', $canonicalMember->user_id)
            ->assertJsonPath('data.children.0.user_id', $child->user_id);

        $this->assertSame(1, \App\Models\Marriage::query()
            ->where('member_id', $canonicalMember->user_id)
            ->where('spouse_id', $coreSpouse->user_id)
            ->count());
    }

    private function createExternalSpouse(
        string $name,
        string $address,
        string $birthYear,
        string $familyTreeId,
        int $level
    ) {
        return $this->createPersonFixture([
            'family_tree_id' => $familyTreeId,
            'legacy_family_tree_id' => null,
            'level' => $level,
            'is_family_member' => false,
            'full_name' => $name,
            'address' => $address,
            'birth_year' => $birthYear,
        ]);
    }

    private function createChild(string $familyTreeId, string $legacyId, string $name, string $birthYear)
    {
        return $this->createPersonFixture([
            'family_tree_id' => $familyTreeId,
            'legacy_family_tree_id' => $legacyId,
            'level' => 3,
            'full_name' => $name,
            'birth_year' => $birthYear,
        ]);
    }
}
