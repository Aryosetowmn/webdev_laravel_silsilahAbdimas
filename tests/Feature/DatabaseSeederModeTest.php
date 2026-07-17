<?php

namespace Tests\Feature;

use App\Models\Marriage;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PrivateFamilyTreeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DatabaseSeederModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_synthetic_mode_bootstraps_an_idempotent_family_that_can_login(): void
    {
        config([
            'family_tree.seed_mode' => 'synthetic',
            'family_tree.login_password' => 'development-seed-test-password',
        ]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $root = User::where('legacy_family_tree_id', 'DEMO-ROOT-1')->firstOrFail();
        $child = User::where('legacy_family_tree_id', 'DEMO-CHILD-1')->firstOrFail();
        $marriage = Marriage::where('member_id', $root->user_id)->firstOrFail();
        $spouse = $marriage->spouse()->firstOrFail();

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('marriages', 1);
        $this->assertDatabaseCount('parent_child_relations', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->assertSame('9000', $root->family_tree_id);
        $this->assertTrue($root->is_family_member);
        $this->assertSame('9000.1', $child->family_tree_id);
        $this->assertTrue($child->is_family_member);
        $this->assertSame('9000.0.1', $spouse->family_tree_id);
        $this->assertFalse($spouse->is_family_member);
        $this->assertNull($spouse->legacy_family_tree_id);

        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $root->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
        ]);

        $this->postJson('/api/users/login', [
            'nit' => 'DEMO-ROOT-1',
            'password' => 'development-seed-test-password',
        ])
            ->assertOk()
            ->assertJsonPath('data.authenticated_member.user_id', $root->user_id);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => User::class,
            'tokenable_id' => $root->user_id,
        ]);
    }

    public function test_none_mode_intentionally_leaves_the_database_empty(): void
    {
        config(['family_tree.seed_mode' => 'none']);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_invalid_seed_mode_fails_instead_of_silently_selecting_a_dataset(): void
    {
        config(['family_tree.seed_mode' => 'unexpected']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FAMILY_SEED_MODE tidak valid');

        $this->seed(DatabaseSeeder::class);
    }

    public function test_private_seeder_rejects_direct_execution_outside_private_mode(): void
    {
        config(['family_tree.seed_mode' => 'synthetic']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FAMILY_SEED_MODE=private');

        $this->seed(PrivateFamilyTreeSeeder::class);
    }
}
