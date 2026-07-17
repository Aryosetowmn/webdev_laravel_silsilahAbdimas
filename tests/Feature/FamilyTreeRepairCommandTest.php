<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyTreeRepairCommandTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_repair_is_a_dry_run_by_default_and_applies_only_with_both_flags(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'Fixture Root',
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => 'stale-spouse-id',
            'legacy_family_tree_id' => null,
            'level' => 99,
            'is_family_member' => false,
            'full_name' => 'Fixture Root Spouse',
        ]);
        $marriage = $this->createMarriageFixture($root, $spouse, 1);

        $laterChild = $this->createPersonFixture([
            'family_tree_id' => 'stale-child-a',
            'legacy_family_tree_id' => '1.2',
            'level' => 99,
            'full_name' => 'ANAK URUTAN LIMA',
        ]);
        $earlierChild = $this->createPersonFixture([
            'family_tree_id' => 'stale-child-b',
            'legacy_family_tree_id' => '1.1',
            'level' => 99,
            'full_name' => 'ANAK URUTAN TIGA',
        ]);
        $laterRelation = $this->createParentChildRelationFixture($root, $laterChild, $marriage, 5);
        $earlierRelation = $this->createParentChildRelationFixture($root, $earlierChild, $marriage, 3);

        $this->artisan('family-tree:repair')
            ->expectsOutputToContain('Dry-run completed')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'user_id' => $earlierChild->user_id,
            'family_tree_id' => 'stale-child-b',
            'level' => 99,
            'parent_id' => null,
        ]);
        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $earlierRelation->id,
            'child_order' => 3,
        ]);

        $this->artisan('family-tree:repair', ['--apply' => true])
            ->expectsOutputToContain('Refusing to write')
            ->assertFailed();

        $this->artisan('family-tree:repair', ['--apply' => true, '--force' => true])
            ->expectsOutputToContain('repair completed')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'user_id' => $spouse->user_id,
            'family_tree_id' => '1.0.1',
            'level' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $earlierChild->user_id,
            'family_tree_id' => '1.1',
            'level' => 2,
            'parent_id' => $root->user_id,
            'parent_marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $laterChild->user_id,
            'family_tree_id' => '1.2',
            'level' => 2,
            'parent_id' => $root->user_id,
            'parent_marriage_id' => $marriage->marriage_id,
            'child_order' => 2,
        ]);
        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $earlierRelation->id,
            'child_order' => 1,
        ]);
        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $laterRelation->id,
            'child_order' => 2,
        ]);
    }

    public function test_family_member_used_as_spouse_keeps_own_structural_id(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'ROOT',
        ]);
        $rootSpouse = $this->createPersonFixture([
            'family_tree_id' => 'stale-root-spouse',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $rootMarriage = $this->createMarriageFixture($root, $rootSpouse, 1);

        $firstParent = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
        ]);
        $secondParent = $this->createPersonFixture([
            'family_tree_id' => '1.2',
            'legacy_family_tree_id' => '1.2',
            'level' => 2,
        ]);
        $this->createParentChildRelationFixture($root, $firstParent, $rootMarriage, 1);
        $this->createParentChildRelationFixture($root, $secondParent, $rootMarriage, 2);

        $firstParentSpouse = $this->createPersonFixture([
            'family_tree_id' => 'stale-parent-spouse-1',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $secondParentSpouse = $this->createPersonFixture([
            'family_tree_id' => 'stale-parent-spouse-2',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $firstParentMarriage = $this->createMarriageFixture($firstParent, $firstParentSpouse, 1);
        $secondParentMarriage = $this->createMarriageFixture($secondParent, $secondParentSpouse, 1);

        $firstCousin = $this->createPersonFixture([
            'family_tree_id' => '1.1.1.1',
            'legacy_family_tree_id' => '1.1.1',
            'level' => 3,
        ]);
        $secondCousin = $this->createPersonFixture([
            'family_tree_id' => '1.2.1.1',
            'legacy_family_tree_id' => '1.2.1',
            'level' => 3,
        ]);
        $this->createParentChildRelationFixture($firstParent, $firstCousin, $firstParentMarriage, 1);
        $this->createParentChildRelationFixture($secondParent, $secondCousin, $secondParentMarriage, 1);

        $cousinMarriage = $this->createMarriageFixture($firstCousin, $secondCousin, 1);
        $cousinMarriage->update(['verification_status' => 'verified']);

        $this->artisan('family-tree:repair', ['--apply' => true, '--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'user_id' => $secondCousin->user_id,
            'family_tree_id' => '1.2.1.1',
            'level' => 3,
        ]);

        $this->authenticateAs($firstCousin);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonPath('data.marriages.0.spouse.user_id', $secondCousin->user_id)
            ->assertJsonPath('data.marriages.0.spouse.family_tree_id', '1.1.1.1.0.1')
            ->assertJsonPath('data.marriages.0.spouse.level', 3);
    }

    public function test_repair_blocks_inverse_marriages_and_testing_sources(): void
    {
        $first = $this->createPersonFixture([
            'family_tree_id' => '9',
            'legacy_family_tree_id' => '9',
            'level' => 2,
            'source' => 'testing',
        ]);
        $second = $this->createPersonFixture([
            'family_tree_id' => '10',
            'legacy_family_tree_id' => '10',
            'level' => 2,
        ]);
        $firstMarriage = $this->createMarriageFixture($first, $second, 1);
        $secondMarriage = $this->createMarriageFixture($second, $first, 1);
        $firstMarriage->update(['verification_status' => 'verified']);
        $secondMarriage->update(['verification_status' => 'verified']);

        $this->artisan('family-tree:repair', ['--apply' => true, '--force' => true])
            ->expectsOutputToContain('Duplicate or inverse marriage pair')
            ->expectsOutputToContain('Testing user')
            ->assertFailed();

        $this->assertDatabaseHas('users', [
            'user_id' => $first->user_id,
            'family_tree_id' => '9',
        ]);
    }

    public function test_repair_blocks_a_persisted_sibling_marriage(): void
    {
        $root = $this->createPersonFixture(['family_tree_id' => '1', 'legacy_family_tree_id' => '1']);
        $externalSpouse = $this->createPersonFixture([
            'family_tree_id' => 'stale-external',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $rootMarriage = $this->createMarriageFixture($root, $externalSpouse, 1);
        $firstChild = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
        ]);
        $secondChild = $this->createPersonFixture([
            'family_tree_id' => '1.2',
            'legacy_family_tree_id' => '1.2',
            'level' => 2,
        ]);
        $this->createParentChildRelationFixture($root, $firstChild, $rootMarriage, 1);
        $this->createParentChildRelationFixture($root, $secondChild, $rootMarriage, 2);
        $invalidMarriage = $this->createMarriageFixture($firstChild, $secondChild, 1);
        $invalidMarriage->update(['verification_status' => 'verified']);

        $this->artisan('family-tree:repair', ['--apply' => true, '--force' => true])
            ->expectsOutputToContain('member and spouse are siblings')
            ->assertFailed();
    }
}
