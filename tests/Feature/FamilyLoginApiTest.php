<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyLoginApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['family_tree.login_password' => 'test-only-password']);
    }

    public function test_login_uses_nit_and_password_from_configuration(): void
    {
        $person = $this->createPersonFixture([
            'family_tree_id' => '1.1.1.1',
            'legacy_family_tree_id' => '1.1.1',
            'level' => 3,
            'full_name' => 'Fixture Grandchild',
        ]);

        $this->postJson('/api/users/login', [
            'nit' => '1.1.1',
            'password' => 'test-only-password',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Login berhasil.')
            ->assertJsonPath('data.authenticated_member.user_id', $person->user_id)
            ->assertJsonPath('data.authenticated_member.nit', '1.1.1')
            ->assertJsonPath('token_type', 'Bearer');

        $this->postJson('/api/users/login', [
            'nit' => '1.1.1',
            'password' => 'wrong-test-password',
        ])->assertUnauthorized();
    }

    public function test_login_fails_safely_when_password_is_not_configured(): void
    {
        foreach ([null, '', '   '] as $misconfiguredPassword) {
            config(['family_tree.login_password' => $misconfiguredPassword]);

            $this->postJson('/api/users/login', [
                'nit' => 'NIT-ANY',
                'password' => 'any-value',
            ])
                ->assertStatus(503)
                ->assertJsonPath('message', 'Konfigurasi login belum tersedia.');
        }
    }
}
