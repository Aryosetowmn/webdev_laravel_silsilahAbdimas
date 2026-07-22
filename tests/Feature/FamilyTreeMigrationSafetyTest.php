<?php

namespace Tests\Feature;

use App\Enums\ParentChildRelationshipType;
use App\Models\ParentChildRelation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class FamilyTreeMigrationSafetyTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_legacy_nit_backfill_only_copies_unique_family_member_ids(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => 'legacy-source-1.1',
            'legacy_family_tree_id' => null,
            'is_family_member' => true,
        ]);
        $externalSpouse = $this->createPersonFixture([
            'family_tree_id' => 'technical-spouse-id',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);

        $migration = require database_path('migrations/2026_07_16_015000_backfill_legacy_nit_safely.php');
        $migration->up();

        $this->assertDatabaseHas('users', [
            'user_id' => $member->user_id,
            'legacy_family_tree_id' => 'legacy-source-1.1',
            'verification_status' => 'needs_review',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $externalSpouse->user_id,
            'legacy_family_tree_id' => null,
        ]);
    }

    public function test_legacy_children_without_marriage_are_exposed_in_a_review_bucket(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'LEGACY PARENT',
        ]);
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => '1.1',
            'parent_id' => $parent->user_id,
            'parent_marriage_id' => null,
            'child_order' => null,
            'level' => 2,
            'full_name' => 'LEGACY CHILD',
        ]);
        $relation = ParentChildRelation::create([
            'parent_id' => $parent->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => null,
            'child_order' => null,
            'verification_status' => 'unverified',
        ]);

        $migration = require database_path('migrations/2026_07_16_040000_stage_unresolved_legacy_marriages.php');
        $migration->up();

        $marriageId = $relation->fresh()->marriage_id;
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $marriageId,
            'member_id' => $parent->user_id,
            'spouse_id' => null,
            'marriage_order' => 1,
            'source' => 'legacy_unresolved',
            'verification_status' => 'needs_review',
        ]);
        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $relation->id,
            'marriage_id' => $marriageId,
            'child_order' => 1,
            'verification_status' => 'needs_review',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $child->user_id,
            'parent_marriage_id' => $marriageId,
            'child_order' => 1,
            'verification_status' => 'needs_review',
        ]);

        $this->authenticateAs($parent);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonPath('data.marriages.0.spouse', null)
            ->assertJsonPath('data.marriages.0.children.0.user_id', $child->user_id);
    }

    public function test_nit_backfill_does_not_copy_ids_after_marriages_exist(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1.1.1.1',
            'legacy_family_tree_id' => null,
            'level' => 3,
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => null,
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $this->createMarriageFixture($member, $spouse, 1);

        $migration = require database_path('migrations/2026_07_16_015000_backfill_legacy_nit_safely.php');
        $migration->up();

        $this->assertDatabaseHas('users', [
            'user_id' => $member->user_id,
            'family_tree_id' => '1.1.1.1',
            'legacy_family_tree_id' => null,
        ]);
    }

    public function test_relationship_semantics_backfill_uses_nit_without_claiming_a_legacy_type(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $marriage = $this->createMarriageFixture($parent, $spouse, 1);
        $child = $this->createPersonFixture([
            'family_tree_id' => 'legacy-child-id',
            'legacy_family_tree_id' => '1.4',
            'level' => 2,
        ]);
        $relation = ParentChildRelation::create([
            'parent_id' => $parent->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $marriage->marriage_id,
            'relationship_type' => null,
            'lineage_order' => null,
            'child_order' => 1,
            'verification_status' => 'verified',
        ]);

        $migration = require database_path(
            'migrations/2026_07_22_000000_add_parent_child_relationship_semantics.php'
        );
        $migration->up();

        $this->assertDatabaseHas('parent_child_relations', [
            'id' => $relation->id,
            'relationship_type' => null,
            'lineage_order' => 4,
            'verification_status' => 'needs_review',
        ]);
    }

    public function test_adopted_relation_without_marriage_uses_the_enum_cast(): void
    {
        $parent = $this->createPersonFixture();
        $child = $this->createPersonFixture();
        $relation = ParentChildRelation::create([
            'parent_id' => $parent->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => null,
            'relationship_type' => ParentChildRelationshipType::ADOPTED,
            'lineage_order' => 1,
            'child_order' => null,
        ]);

        $this->assertSame(
            ParentChildRelationshipType::ADOPTED,
            $relation->fresh()->relationship_type
        );
        $this->assertNull($relation->fresh()->marriage_id);
        $this->assertNull($relation->fresh()->child_order);
    }

    public function test_relationship_semantics_migration_rejects_existing_nit_lineage_mismatch(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $marriage = $this->createMarriageFixture($parent, $spouse, 1);
        $child = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
        ]);
        ParentChildRelation::create([
            'parent_id' => $parent->user_id,
            'child_id' => $child->user_id,
            'marriage_id' => $marriage->marriage_id,
            'relationship_type' => ParentChildRelationshipType::BIOLOGICAL,
            'lineage_order' => 2,
            'child_order' => 1,
        ]);

        $migration = require database_path(
            'migrations/2026_07_22_000000_add_parent_child_relationship_semantics.php'
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('NIT-lineage mismatch');

        $migration->up();
    }
}
