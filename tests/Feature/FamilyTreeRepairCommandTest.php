<?php

namespace Tests\Feature;

use App\Enums\MarriageRole;
use App\Enums\PersonGender;
use App\Services\FamilyTreeRepairService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $laterRelation = $this->createParentChildRelationFixture(
            $root,
            $laterChild,
            $marriage,
            5,
            lineageOrder: 2
        );
        $earlierRelation = $this->createParentChildRelationFixture(
            $root,
            $earlierChild,
            $marriage,
            3,
            lineageOrder: 1
        );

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
            'family_tree_id' => '1.1.1',
            'level' => 2,
            'parent_id' => $root->user_id,
            'parent_marriage_id' => $marriage->marriage_id,
            'child_order' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $laterChild->user_id,
            'family_tree_id' => '1.1.2',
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
            'family_tree_id' => '1.1.2.1.1',
            'level' => 3,
        ]);

        $this->authenticateAs($firstCousin);

        $this->getJson('/api/family-tree')
            ->assertOk()
            ->assertJsonPath('data.marriages.0.spouse.user_id', $secondCousin->user_id)
            ->assertJsonPath('data.marriages.0.spouse.family_tree_id', '1.1.2.1.1')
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

    public function test_repair_reports_nit_lineage_mismatch_without_mutating_nit(): void
    {
        $parent = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
        ]);
        $marriage = $this->createMarriageFixture(
            $parent,
            $this->createPersonFixture([
                'family_tree_id' => '1.0.1',
                'legacy_family_tree_id' => null,
                'is_family_member' => false,
            ]),
            1
        );
        $child = $this->createPersonFixture([
            'family_tree_id' => 'stale-child-id',
            'legacy_family_tree_id' => '1.1',
            'level' => 2,
        ]);
        $relation = $this->createParentChildRelationFixture(
            $parent,
            $child,
            $marriage,
            1,
            lineageOrder: 2
        );

        $report = app(FamilyTreeRepairService::class)->analyze();

        $this->assertContains(
            "NIT-lineage mismatch in relation {$relation->id}: NIT implies 1, relation stores 2.",
            $report['errors']
        );
        $this->assertSame('1.1', $child->fresh()->legacy_family_tree_id);
        $this->assertSame('stale-child-id', $child->fresh()->family_tree_id);
    }

    public function test_repair_reports_legacy_unclassified_marriage_without_guessing_roles(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'gender' => null,
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
            'gender' => null,
        ]);
        $marriage = $this->createMarriageFixture($member, $spouse, 1);

        $report = app(FamilyTreeRepairService::class)->analyze();

        $this->assertSame([], $report['errors']);
        $this->assertSame(1, $report['stats']['unclassified_marriages']);
        $this->assertTrue(
            collect($report['marriage_issues'])->contains(fn (array $issue) => $issue['marriage_id'] === $marriage->marriage_id
                && $issue['code'] === 'unclassified_marriage'
                && $issue['member_role'] === null
                && $issue['spouse_role'] === null
                && $issue['family_head_position'] === null
            )
        );
    }

    public function test_repair_detects_a_wife_in_multiple_marriages_across_both_positions(): void
    {
        $wife = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'gender' => PersonGender::FEMALE->value,
        ]);
        $firstHusband = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
            'gender' => PersonGender::MALE->value,
        ]);
        $secondHusband = $this->createPersonFixture([
            'family_tree_id' => '2',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
            'gender' => PersonGender::MALE->value,
        ]);

        $firstMarriage = $this->createMarriageFixture($wife, $firstHusband, 1);
        $firstMarriage->forceFill([
            'member_role' => MarriageRole::WIFE->value,
            'spouse_role' => MarriageRole::HUSBAND->value,
            'verification_status' => 'verified',
        ])->save();
        $secondMarriage = $this->createMarriageFixture($secondHusband, $wife, 1);
        $secondMarriage->forceFill([
            'member_role' => MarriageRole::HUSBAND->value,
            'spouse_role' => MarriageRole::WIFE->value,
            'verification_status' => 'verified',
        ])->save();

        $report = app(FamilyTreeRepairService::class)->analyze();

        $this->assertContains(
            sprintf(
                'Invalid wife role for user %d: classified in multiple marriages (%s).',
                $wife->user_id,
                implode(', ', [$firstMarriage->marriage_id, $secondMarriage->marriage_id])
            ),
            $report['errors']
        );
        $this->assertCount(
            2,
            collect($report['marriage_issues'])
                ->where('code', 'wife_multiple_husbands')
        );
    }

    public function test_repair_reports_invalid_gender_and_gender_role_mismatch_with_curation_context(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'gender' => PersonGender::MALE->value,
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
            'gender' => null,
        ]);
        $marriage = $this->createMarriageFixture($member, $spouse, 1);
        $marriage->forceFill([
            'member_role' => MarriageRole::WIFE->value,
            'spouse_role' => MarriageRole::HUSBAND->value,
        ])->save();
        DB::table('users')->where('user_id', $spouse->user_id)->update([
            'gender' => 'unsupported',
        ]);

        $report = app(FamilyTreeRepairService::class)->analyze();

        $this->assertContains(
            "Invalid gender for user {$spouse->user_id}: unsupported.",
            $report['errors']
        );
        $this->assertContains(
            "Gender-role mismatch for marriage {$marriage->marriage_id} member {$member->user_id}.",
            $report['errors']
        );
        $issues = collect($report['marriage_issues']);
        $this->assertTrue($issues->contains(fn (array $issue) => $issue['marriage_id'] === $marriage->marriage_id
            && $issue['code'] === 'invalid_spouse_gender'
            && $issue['spouse_gender'] === 'unsupported'
        ));
        $this->assertTrue($issues->contains(fn (array $issue) => $issue['marriage_id'] === $marriage->marriage_id
            && $issue['code'] === 'member_gender_role_mismatch'
            && $issue['family_head_user_id'] === $spouse->user_id
        ));
    }

    public function test_spouse_only_user_with_family_member_true_does_not_block_repair(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'is_family_member' => true,
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => '1.0.1',
            'level' => 2,
            'is_family_member' => true, // Flagged as family member but used only as a spouse
        ]);
        $marriage = $this->createMarriageFixture($root, $spouse, 1);
        $marriage->forceFill(['verification_status' => 'verified'])->save();

        $report = app(FamilyTreeRepairService::class)->applyForRoot($root->user_id);

        $this->assertSame([], $report['errors']);
        $this->assertContains("User {$spouse->user_id} is spouse-only but is_family_member is true.", $report['warnings']);
    }

    public function test_orphan_legacy_user_with_parent_id_does_not_block_root_repair(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'is_family_member' => true,
        ]);
        $orphanUser = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => '1.0.1',
            'parent_id' => $root->user_id, // Legacy parent_id set on user table
            'level' => 2,
            'is_family_member' => true, // Orphan user without parent_child_relations row
        ]);
        $marriage = $this->createMarriageFixture($root, $orphanUser, 1);
        $marriage->forceFill(['verification_status' => 'verified'])->save();

        $report = app(FamilyTreeRepairService::class)->applyForRoot($root->user_id);

        $this->assertSame([], $report['errors']);
        $this->assertContains("Orphan user {$orphanUser->user_id}: legacy parent_id has no explicit parent-child relation.", $report['warnings']);
    }
}
