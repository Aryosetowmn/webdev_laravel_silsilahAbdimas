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
            'family_tree_id' => null,
            'legacy_family_tree_id' => null,
            'level' => null,
            'is_family_member' => false,
            'full_name' => 'Fixture Root Spouse',
            'address' => 'Alamat Fixture Cabang A',
        ]);
        $rootMarriage = $this->createMarriageFixture($rootMember, $rootSpouse, 1);

        $firstChild = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
            'full_name' => 'Fixture First Child',
            'address' => 'Alamat Fixture Cabang B',
        ]);
        $this->createParentChildRelationFixture($rootMember, $firstChild, $rootMarriage, 1);

        $firstChildSpouse = $this->createPersonFixture([
            'family_tree_id' => null,
            'legacy_family_tree_id' => null,
            'level' => null,
            'is_family_member' => false,
            'full_name' => 'Fixture Child Spouse',
            'address' => 'Alamat Fixture Cabang B',
        ]);
        $firstChildMarriage = $this->createMarriageFixture($firstChild, $firstChildSpouse, 1);

        $grandchild = $this->createPersonFixture([
            'family_tree_id' => '1.1.1.1',
            'legacy_family_tree_id' => '1.1.1',
            'level' => 3,
            'full_name' => 'Fixture Grandchild',
            'address' => 'Alamat Fixture Cabang B',
            'birth_year' => '1907',
        ]);
        $this->createParentChildRelationFixture($firstChild, $grandchild, $firstChildMarriage, 1);

        $this->authenticateAs($rootMember);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertExactJson([
                'message' => 'Silsilah berdasarkan anggota yang sedang login',
                'data' => [
                    'user_id' => $rootMember->user_id,
                    'family_tree_id' => '1',
                    'level' => 1,
                    'full_name' => 'Fixture Root',
                    'address' => 'Alamat Fixture Cabang A',
                    'birth_year' => null,
                    'avatar' => null,
                    'avatar_url' => null,
                    'marriages' => [[
                        'marriage_id' => $rootMarriage->marriage_id,
                        'marriage_order' => 1,
                        'spouse' => [
                            'user_id' => $rootSpouse->user_id,
                            'family_tree_id' => '1.0.1',
                            'level' => 1,
                            'full_name' => 'Fixture Root Spouse',
                            'address' => 'Alamat Fixture Cabang A',
                            'birth_year' => null,
                            'avatar' => null,
                            'avatar_url' => null,
                        ],
                        'children' => [[
                            'user_id' => $firstChild->user_id,
                            'family_tree_id' => '1.1',
                            'level' => 2,
                            'child_order' => 1,
                            'full_name' => 'Fixture First Child',
                            'address' => 'Alamat Fixture Cabang B',
                            'birth_year' => null,
                            'avatar' => null,
                            'avatar_url' => null,
                            'marriages' => [[
                                'marriage_id' => $firstChildMarriage->marriage_id,
                                'marriage_order' => 1,
                                'spouse' => [
                                    'user_id' => $firstChildSpouse->user_id,
                                    'family_tree_id' => '1.1.0.1',
                                    'level' => 2,
                                    'full_name' => 'Fixture Child Spouse',
                                    'address' => 'Alamat Fixture Cabang B',
                                    'birth_year' => null,
                                    'avatar' => null,
                                    'avatar_url' => null,
                                ],
                                'children' => [[
                                    'user_id' => $grandchild->user_id,
                                    'family_tree_id' => '1.1.1.1',
                                    'level' => 3,
                                    'child_order' => 1,
                                    'full_name' => 'Fixture Grandchild',
                                    'address' => 'Alamat Fixture Cabang B',
                                    'birth_year' => '1907',
                                    'avatar' => null,
                                    'avatar_url' => null,
                                    'marriages' => [],
                                ]],
                            ]],
                        ]],
                    ]],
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
        $secondSpouse = $this->createExternalSpouse('SITI KEDUA', 'Alamat Contoh Dua', '1960');
        $secondMarriage = $this->createMarriageFixture($member, $secondSpouse, 2);
        $firstSpouse = $this->createExternalSpouse('SITI PERTAMA', 'Alamat Contoh', '1955');
        $firstMarriage = $this->createMarriageFixture($member, $firstSpouse, 1);

        $m2c2 = $this->createChild('9.1.2.2', '9.1.4', 'ANAK KEDUA DARI PASANGAN KEDUA', '1988');
        $this->createParentChildRelationFixture($member, $m2c2, $secondMarriage, 2);
        $m2c1 = $this->createChild('9.1.2.1', '9.1.3', 'ANAK PERTAMA DARI PASANGAN KEDUA', '1985');
        $this->createParentChildRelationFixture($member, $m2c1, $secondMarriage, 1);
        $m1c2 = $this->createChild('9.1.1.2', '9.1.2', 'ANAK KEDUA DARI PASANGAN PERTAMA', '1978');
        $this->createParentChildRelationFixture($member, $m1c2, $firstMarriage, 2);
        $m1c1 = $this->createChild('9.1.1.1', '9.1.1', 'ANAK PERTAMA DARI PASANGAN PERTAMA', '1975');
        $this->createParentChildRelationFixture($member, $m1c1, $firstMarriage, 1);

        $this->authenticateAs($member);

        $response = $this->getJson('/api/family-tree')->assertOk();

        $response->assertJsonPath('data.marriages.0.marriage_id', $firstMarriage->marriage_id);
        $response->assertJsonPath('data.marriages.0.marriage_order', 1);
        $response->assertJsonPath('data.marriages.0.spouse.family_tree_id', '9.1.0.1');
        $response->assertJsonPath('data.marriages.0.spouse.level', 2);
        $response->assertJsonPath('data.marriages.0.children.0.family_tree_id', '9.1.1.1');
        $response->assertJsonPath('data.marriages.0.children.0.child_order', 1);
        $response->assertJsonPath('data.marriages.0.children.1.family_tree_id', '9.1.1.2');
        $response->assertJsonPath('data.marriages.0.children.1.child_order', 2);
        $response->assertJsonPath('data.marriages.1.marriage_id', $secondMarriage->marriage_id);
        $response->assertJsonPath('data.marriages.1.marriage_order', 2);
        $response->assertJsonPath('data.marriages.1.spouse.family_tree_id', '9.1.0.2');
        $response->assertJsonPath('data.marriages.1.spouse.level', 2);
        $response->assertJsonPath('data.marriages.1.children.0.family_tree_id', '9.1.2.1');
        $response->assertJsonPath('data.marriages.1.children.0.child_order', 1);
        $response->assertJsonPath('data.marriages.1.children.1.family_tree_id', '9.1.2.2');
        $response->assertJsonPath('data.marriages.1.children.1.child_order', 2);
        $response->assertJsonPath('meta.authenticated_member_id', $member->user_id);
        $response->assertJsonPath('meta.subtree_root_id', $member->user_id);
    }

    private function createExternalSpouse(string $name, string $address, string $birthYear)
    {
        return $this->createPersonFixture([
            'family_tree_id' => null,
            'legacy_family_tree_id' => null,
            'level' => null,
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
