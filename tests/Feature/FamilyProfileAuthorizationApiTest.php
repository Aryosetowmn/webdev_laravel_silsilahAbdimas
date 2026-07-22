<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyProfileAuthorizationApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['family_tree.login_password' => 'test-only-password']);
    }

    public function test_login_token_can_read_and_update_own_profile_then_logout_revokes_it(): void
    {
        $person = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => 'NIT-PROFILE-OWNER',
            'level' => 2,
            'full_name' => 'PEMILIK PROFIL',
            'address' => 'Alamat Awal',
        ]);

        $login = $this->postJson('/api/users/login', [
            'nit' => 'NIT-PROFILE-OWNER',
            'password' => 'test-only-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.authenticated_member.user_id', $person->user_id)
            ->assertJsonPath('token_type', 'Bearer');

        $token = $login->json('access_token');
        $this->assertIsString($token);
        $this->assertNotSame('', trim($token));
        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($token)
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.user_id', $person->user_id)
            ->assertJsonPath('data.nit', 'NIT-PROFILE-OWNER');

        $this->withToken($token)
            ->patchJson('/api/profile', [
                'full_name' => 'PEMILIK PROFIL REVISI',
                'address' => 'Alamat Profil Revisi',
            ])
            ->assertOk()
            ->assertJsonPath('data.user_id', $person->user_id)
            ->assertJsonPath('data.full_name', 'PEMILIK PROFIL REVISI')
            ->assertJsonPath('data.address', 'Alamat Profil Revisi');

        $this->withToken($token)
            ->postJson('/api/users/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson('/api/profile')
            ->assertUnauthorized();
    }

    public function test_every_family_write_route_rejects_an_unauthenticated_request(): void
    {
        $requests = [
            ['patchJson', '/api/profile', []],
            ['postJson', '/api/users/logout', []],
            ['postJson', '/api/family-members/1/children', []],
            ['patchJson', '/api/family-members/1', []],
            ['deleteJson', '/api/family-members/1', []],
            ['postJson', '/api/family-members/1/marriages', [
                'member_role' => 'husband',
                'spouse_unknown' => true,
            ]],
            ['patchJson', '/api/marriages/1', []],
            ['deleteJson', '/api/marriages/1', []],
            ['patchJson', '/api/parent-child-relations/1', []],
        ];

        foreach ($requests as [$method, $uri, $payload]) {
            $this->{$method}($uri, $payload)->assertUnauthorized();
        }
    }

    public function test_profile_and_family_token_abilities_are_enforced(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-ABILITY-OWNER',
            'full_name' => 'PEMILIK TOKEN ABILITY',
        ]);

        $profileToken = $member->createToken('profile-only', ['profile:self'])->plainTextToken;
        $this->withToken($profileToken)
            ->getJson('/api/profile')
            ->assertOk();
        $this->withToken($profileToken)
            ->patchJson('/api/family-members/'.$member->user_id, [
                'full_name' => 'NAMA TIDAK BOLEH BERUBAH',
            ])
            ->assertForbidden();

        Auth::forgetGuards();
        $familyToken = $member->createToken('family-only', ['family:manage'])->plainTextToken;
        $this->withToken($familyToken)
            ->patchJson('/api/profile', ['address' => 'Tidak boleh berubah'])
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'user_id' => $member->user_id,
            'full_name' => 'PEMILIK TOKEN ABILITY',
        ]);
    }

    public function test_parent_child_and_siblings_can_update_factual_data_within_the_same_tree(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-ROOT-ONE',
            'level' => 1,
            'full_name' => 'ROOT SATU',
        ]);
        $marriage = $this->createMarriageFixture(
            $root,
            $this->externalSpouse('PASANGAN ROOT SATU'),
            1
        );
        $firstChild = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => 'NIT-CHILD-ONE',
            'level' => 2,
            'full_name' => 'ANAK PERTAMA',
        ]);
        $secondChild = $this->createPersonFixture([
            'family_tree_id' => '1.2',
            'legacy_family_tree_id' => 'NIT-CHILD-TWO',
            'level' => 2,
            'full_name' => 'ANAK KEDUA',
        ]);
        $this->createParentChildRelationFixture($root, $firstChild, $marriage, 1);
        $this->createParentChildRelationFixture($root, $secondChild, $marriage, 2);

        $this->authenticateAs($firstChild);

        $this->patchJson('/api/family-members/'.$root->user_id, [
            'address' => 'Alamat root dikoreksi anak',
        ])
            ->assertOk()
            ->assertJsonPath('data.address', 'Alamat root dikoreksi anak');

        $this->patchJson('/api/family-members/'.$secondChild->user_id, [
            'full_name' => 'ANAK KEDUA REVISI',
        ])
            ->assertOk()
            ->assertJsonPath('data.full_name', 'ANAK KEDUA REVISI');

        $this->authenticateAs($root);

        $this->patchJson('/api/family-members/'.$firstChild->user_id, [
            'birth_year' => '1980',
        ])
            ->assertOk()
            ->assertJsonPath('data.birth_year', '1980');
    }

    public function test_family_factual_update_rejects_identity_avatar_and_relation_fields(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-IMMUTABLE',
            'full_name' => 'ANGGOTA FAKTUAL',
        ]);
        $this->authenticateAs($member);

        $this->patchJson('/api/profile', [
            'nit' => 'NIT-DIUBAH-DARI-PROFIL',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nit');

        $this->patchJson('/api/family-members/'.$member->user_id, [
            'nit' => 'NIT-DIUBAH',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nit');

        $this->patchJson('/api/family-members/'.$member->user_id, [
            'avatar' => null,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('avatar');

        $this->patchJson('/api/profile', [
            'relationship_type' => 'adopted',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('relationship_type');

        $this->patchJson('/api/family-members/'.$member->user_id, [
            'lineage_order' => 99,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lineage_order');

        $this->assertDatabaseHas('users', [
            'user_id' => $member->user_id,
            'legacy_family_tree_id' => 'NIT-IMMUTABLE',
            'avatar' => null,
        ]);
    }

    public function test_member_cannot_update_an_unrelated_family_tree(): void
    {
        $actor = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-ROOT-ONE',
            'full_name' => 'ROOT SATU',
        ]);
        $unrelated = $this->createPersonFixture([
            'family_tree_id' => '2',
            'legacy_family_tree_id' => 'NIT-ROOT-TWO',
            'full_name' => 'ROOT DUA',
            'address' => 'Alamat Tidak Boleh Berubah',
        ]);
        $this->authenticateAs($actor);

        $this->patchJson('/api/family-members/'.$unrelated->user_id, [
            'address' => 'Percobaan perubahan tanpa izin',
        ])->assertForbidden();

        $this->assertDatabaseHas('users', [
            'user_id' => $unrelated->user_id,
            'address' => 'Alamat Tidak Boleh Berubah',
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
