<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class CredentialContextApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['family_tree.login_password' => 'credential-context-password']);
    }

    public function test_every_family_read_endpoint_requires_authentication(): void
    {
        $uris = [
            '/api/profile',
            '/api/family-tree',
            '/api/family/count',
            '/api/family-members',
            '/api/family-members/1',
            '/api/family-members/1/marriages',
            '/api/marriages/1',
            '/api/parent-child-relations/1',
            '/api/export-users',
        ];

        foreach ($uris as $uri) {
            $this->getJson($uri)->assertUnauthorized();
        }
    }

    public function test_api_errors_remain_json_without_an_accept_header(): void
    {
        $this->get('/api/profile')
            ->assertUnauthorized()
            ->assertHeader('content-type', 'application/json')
            ->assertHeader('cache-control', 'max-age=0, no-store, private');

        $this->post('/api/users/login', [])
            ->assertUnprocessable()
            ->assertHeader('content-type', 'application/json')
            ->assertHeader('cache-control', 'max-age=0, no-store, private')
            ->assertJsonValidationErrors(['nit', 'password']);
    }

    public function test_login_uses_only_nit_password_and_optional_device_name(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-CREDENTIAL-MEMBER',
            'full_name' => 'ANGGOTA CREDENTIAL',
        ]);

        $login = $this->postJson('/api/users/login', [
            'nit' => 'NIT-CREDENTIAL-MEMBER',
            'password' => 'credential-context-password',
            'device_name' => 'credential-context-test',
        ])
            ->assertOk()
            ->assertHeader('cache-control', 'max-age=0, no-store, private')
            ->assertJsonPath('data.authenticated_member.user_id', $member->user_id)
            ->assertJsonPath('data.authenticated_member.nit', 'NIT-CREDENTIAL-MEMBER')
            ->assertJsonPath('token_type', 'Bearer');

        $this->assertIsString($login->json('access_token'));

        $this->postJson('/api/users/login', [
            'nit' => 'NIT-CREDENTIAL-MEMBER',
            'family_tree_id' => 'NIT-CREDENTIAL-MEMBER',
            'password' => 'credential-context-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('family_tree_id');

        $this->postJson('/api/users/login', [
            'nit' => 'NIT-CREDENTIAL-MEMBER',
            'legacy_family_tree_id' => 'NIT-CREDENTIAL-MEMBER',
            'password' => 'credential-context-password',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('legacy_family_tree_id');
    }

    public function test_non_core_unknown_and_wrong_password_logins_share_a_generic_error(): void
    {
        $coreMember = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-CORE',
            'is_family_member' => true,
        ]);
        $externalSpouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'nit' => 'NIT-EXTERNAL',
            'level' => 1,
            'is_family_member' => false,
        ]);

        $external = $this->postJson('/api/users/login', [
            'nit' => $externalSpouse->nit,
            'password' => 'credential-context-password',
        ])->assertUnauthorized();

        $unknown = $this->postJson('/api/users/login', [
            'nit' => 'NIT-TIDAK-ADA',
            'password' => 'credential-context-password',
        ])->assertUnauthorized();

        $wrongPassword = $this->postJson('/api/users/login', [
            'nit' => $coreMember->nit,
            'password' => 'password-yang-salah',
        ])->assertUnauthorized();

        $this->assertSame('NIT atau password tidak valid.', $external->json('message'));
        $this->assertSame($external->json('message'), $unknown->json('message'));
        $this->assertSame($external->json('message'), $wrongPassword->json('message'));
    }

    public function test_login_attempts_are_rate_limited_per_ip_and_nit(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-RATE-LIMIT',
        ]);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/users/login', [
                'nit' => $member->nit,
                'password' => 'wrong-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/users/login', [
            'nit' => $member->nit,
            'password' => 'credential-context-password',
        ])->assertTooManyRequests();
    }

    public function test_profile_and_tree_are_derived_from_the_token_owner(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-ROOT-CONTEXT',
            'level' => 1,
            'full_name' => 'ROOT CONTEXT',
        ]);
        $rootSpouse = $this->externalSpouse('PASANGAN ROOT CONTEXT');
        $rootMarriage = $this->createMarriageFixture($root, $rootSpouse, 1);
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'nit' => 'NIT-CHILD-CONTEXT',
            'level' => 2,
            'full_name' => 'CHILD CONTEXT',
        ]);
        $this->createParentChildRelationFixture($root, $child, $rootMarriage, 1);
        $childSpouse = $this->externalSpouse('PASANGAN CHILD CONTEXT');
        $childMarriage = $this->createMarriageFixture($child, $childSpouse, 1);
        $grandchild = $this->createPersonFixture([
            'family_tree_id' => '1.1.1.1',
            'nit' => 'NIT-GRANDCHILD-CONTEXT',
            'level' => 3,
            'full_name' => 'GRANDCHILD CONTEXT',
        ]);
        $this->createParentChildRelationFixture($child, $grandchild, $childMarriage, 1);

        $login = $this->postJson('/api/users/login', [
            'nit' => $child->nit,
            'password' => 'credential-context-password',
        ])->assertOk();
        $token = $login->json('access_token');

        $this->withToken($token)
            ->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.user_id', $child->user_id)
            ->assertJsonPath('data.nit', $child->nit);

        $this->withToken($token)
            ->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonPath('data.user_id', $child->user_id)
            ->assertJsonPath('data.marriages.0.children.0.user_id', $grandchild->user_id)
            ->assertJsonPath('meta.authenticated_member_id', $child->user_id)
            ->assertJsonPath('meta.subtree_root_id', $child->user_id)
            ->assertJsonMissing(['user_id' => $root->user_id]);

        $this->withToken($token)
            ->getJson('/api/family/count')
            ->assertOk()
            ->assertJsonPath('data.root.user_id', $child->user_id)
            ->assertJsonPath('data.total_members', 2);
    }

    public function test_family_lists_and_direct_resources_are_isolated_by_family(): void
    {
        $actor = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-FAMILY-ONE',
            'full_name' => 'FAMILY ONE',
        ]);
        $unrelated = $this->createPersonFixture([
            'family_tree_id' => '2',
            'nit' => 'NIT-FAMILY-TWO',
            'full_name' => 'FAMILY TWO',
        ]);
        $unrelatedMarriage = $this->createMarriageFixture(
            $unrelated,
            $this->externalSpouse('PASANGAN FAMILY TWO'),
            1
        );
        $unrelatedChild = $this->createPersonFixture([
            'family_tree_id' => '2.1',
            'nit' => 'NIT-FAMILY-TWO-CHILD',
            'level' => 2,
        ]);
        $unrelatedRelation = $this->createParentChildRelationFixture(
            $unrelated,
            $unrelatedChild,
            $unrelatedMarriage,
            1
        );
        $this->authenticateAs($actor);

        $this->getJson('/api/family-members')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $actor->user_id)
            ->assertJsonPath('meta.authenticated_member_id', $actor->user_id)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissing(['user_id' => $unrelated->user_id]);

        $this->getJson('/api/family-members/'.$unrelated->user_id)
            ->assertForbidden();
        $this->getJson('/api/family-members/'.$unrelated->user_id.'/marriages')
            ->assertForbidden();
        $this->getJson('/api/marriages/'.$unrelatedMarriage->marriage_id)
            ->assertForbidden();
        $this->getJson('/api/parent-child-relations/'.$unrelatedRelation->id)
            ->assertForbidden();
        $this->postJson('/api/family-members/'.$unrelated->user_id.'/children', [])
            ->assertForbidden();
        $this->postJson('/api/family-members/'.$unrelated->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse_unknown' => true,
        ])
            ->assertForbidden();
        $this->patchJson('/api/marriages/'.$unrelatedMarriage->marriage_id, [])
            ->assertForbidden();
        $this->deleteJson('/api/marriages/'.$unrelatedMarriage->marriage_id)
            ->assertForbidden();
        $this->patchJson('/api/parent-child-relations/'.$unrelatedRelation->id, [])
            ->assertForbidden();
    }

    public function test_export_contains_only_the_authenticated_connected_family(): void
    {
        Excel::fake();

        $actor = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-EXPORT-ROOT',
        ]);
        $marriage = $this->createMarriageFixture(
            $actor,
            $this->externalSpouse('PASANGAN EXPORT'),
            1
        );
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'nit' => 'NIT-EXPORT-CHILD',
            'level' => 2,
        ]);
        $this->createParentChildRelationFixture($actor, $child, $marriage, 1);
        $this->createPersonFixture([
            'family_tree_id' => '2',
            'nit' => 'NIT-EXPORT-UNRELATED',
        ]);
        $this->authenticateAs($actor);

        $this->get('/api/export-users')->assertOk();

        Excel::assertDownloaded(
            'silsilah-member-'.$actor->user_id.'.xlsx',
            function ($export): bool {
                $familyTreeIds = collect($export->array())->pluck(0)->all();

                return $familyTreeIds === ['1', '1.1'];
            }
        );
    }

    public function test_logout_returns_successful_response(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-MULTI-TOKEN',
        ]);
        $token = app(\App\Services\JwtAuthService::class)->generateToken($member, ['profile:self']);

        $this->withToken($token)
            ->postJson('/api/users/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logout berhasil.');
    }

    public function test_removed_legacy_routes_return_not_found(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'nit' => 'NIT-LEGACY-ROUTES',
        ]);
        $this->authenticateAs($member);

        $requests = [
            ['getJson', '/api/users'],
            ['getJson', '/api/user/1'],
            ['getJson', '/api/users/tree/1'],
            ['getJson', '/api/family-tree/1'],
            ['getJson', '/api/family/count/1'],
            ['getJson', '/api/search'],
            ['getJson', '/api/user/find'],
            ['getJson', '/api/users/1/marriages'],
            ['postJson', '/api/users'],
            ['postJson', '/api/users/no-tree'],
            ['postJson', '/api/users/add-child'],
            ['postJson', '/api/user/update/1'],
            ['postJson', '/api/marriages'],
            ['postJson', '/api/spouse'],
            ['putJson', '/api/family/update-profile'],
            ['putJson', '/api/family/update-children'],
        ];

        foreach ($requests as [$method, $uri]) {
            $this->{$method}($uri)->assertNotFound();
        }
    }

    private function externalSpouse(string $name): User
    {
        return $this->createPersonFixture([
            'family_tree_id' => null,
            'nit' => null,
            'level' => null,
            'is_family_member' => false,
            'full_name' => $name,
        ]);
    }
}
