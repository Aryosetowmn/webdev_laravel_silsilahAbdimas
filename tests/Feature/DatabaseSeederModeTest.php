<?php

namespace Tests\Feature;

use App\Enums\ParentChildRelationshipType;
use App\Models\Marriage;
use App\Models\ParentChildRelation;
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
        $marriage = Marriage::where('member_id', $root->user_id)
            ->where('marriage_order', 1)
            ->firstOrFail();
        $secondMarriage = Marriage::where('member_id', $root->user_id)
            ->where('marriage_order', 2)
            ->firstOrFail();
        $spouse = $marriage->spouse()->firstOrFail();

        $adoptedBeforeMarriage = User::where('legacy_family_tree_id', 'DEMO-ADOPTED-1')->firstOrFail();
        $adoptedDescendant = User::where('legacy_family_tree_id', 'DEMO-ADOPTED-DESCENDANT-1')->firstOrFail();
        $coupleAdopted = User::where('legacy_family_tree_id', 'DEMO-COUPLE-ADOPTED-1')->firstOrFail();
        $adoptedMarriage = Marriage::where('member_id', $adoptedBeforeMarriage->user_id)
            ->where('marriage_order', 1)
            ->firstOrFail();
        $legacyUnclassifiedMarriage = Marriage::where('member_id', $adoptedBeforeMarriage->user_id)
            ->where('marriage_order', 2)
            ->firstOrFail();

        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('marriages', 4);
        $this->assertDatabaseCount('parent_child_relations', 4);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->assertSame('9000', $root->family_tree_id);
        $this->assertTrue($root->is_family_member);
        $this->assertSame('9000.1.1', $child->family_tree_id);
        $this->assertTrue($child->is_family_member);
        $this->assertSame('9000.0.1', $spouse->family_tree_id);
        $this->assertFalse($spouse->is_family_member);
        $this->assertNull($spouse->legacy_family_tree_id);
        $this->assertSame('9000.a.2', $adoptedBeforeMarriage->family_tree_id);
        $this->assertSame('9000.1.2', $coupleAdopted->family_tree_id);

        $this->assertDatabaseHas('users', [
            'user_id' => $root->user_id,
            'gender' => 'male',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $spouse->user_id,
            'gender' => 'female',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $secondMarriage->spouse()->firstOrFail()->user_id,
            'gender' => 'female',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $child->user_id,
            'gender' => 'male',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $adoptedDescendant->user_id,
            'gender' => 'female',
        ]);
        $this->assertNull($adoptedBeforeMarriage->getRawOriginal('gender'));
        $this->assertNull($coupleAdopted->getRawOriginal('gender'));
        $this->assertNull($adoptedMarriage->spouse()->firstOrFail()->getRawOriginal('gender'));

        foreach ([$marriage, $secondMarriage, $adoptedMarriage] as $roleAwareMarriage) {
            $this->assertDatabaseHas('marriages', [
                'marriage_id' => $roleAwareMarriage->marriage_id,
                'member_role' => 'husband',
                'spouse_role' => 'wife',
            ]);
        }
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $legacyUnclassifiedMarriage->marriage_id,
            'member_role' => null,
            'spouse_role' => null,
        ]);
        $this->assertNull(
            $legacyUnclassifiedMarriage->spouse()->firstOrFail()->getRawOriginal('gender')
        );

        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $root->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
            'relationship_type' => ParentChildRelationshipType::BIOLOGICAL->value,
            'lineage_order' => 1,
        ]);
        $this->assertDatabaseHas('parent_child_relations', [
            'parent_id' => $root->user_id,
            'child_id' => $adoptedBeforeMarriage->user_id,
            'marriage_id' => null,
            'child_order' => null,
            'relationship_type' => ParentChildRelationshipType::ADOPTED->value,
            'lineage_order' => 2,
        ]);
        $this->assertSame(
            ParentChildRelationshipType::ADOPTED,
            ParentChildRelation::where('child_id', $coupleAdopted->user_id)->firstOrFail()->relationship_type
        );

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

    public function test_private_mode_is_rejected_outside_the_local_environment(): void
    {
        config(['family_tree.seed_mode' => 'private']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_ENV=local');

        $this->seed(DatabaseSeeder::class);
    }

    public function test_private_mode_fails_closed_when_the_internal_payload_is_missing(): void
    {
        $this->app['env'] = 'local';
        config([
            'family_tree.seed_mode' => 'private',
            'family_tree.private_seed.path' => 'private-data/payload-yang-tidak-ada.json',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Dapatkan payload melalui jalur internal tim');

        $this->seed(DatabaseSeeder::class);
    }
}
