<?php

namespace Tests\Feature;

use App\Enums\MarriageRole;
use App\Enums\PersonGender;
use App\Models\Marriage;
use App\Models\User;
use App\Services\MarriageRoleService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MarriageRoleDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_adds_nullable_classification_and_replaces_spouse_uniqueness(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'gender'));
        $this->assertTrue(Schema::hasColumn('marriages', 'member_role'));
        $this->assertTrue(Schema::hasColumn('marriages', 'spouse_role'));

        $indexes = collect(DB::select("PRAGMA index_list('marriages')"))
            ->keyBy(fn ($index) => (string) $index->name);
        $this->assertFalse($indexes->has('marriages_spouse_id_unique'));
        $this->assertSame(0, (int) $indexes->get('marriages_spouse_id_index')->unique);
        $this->assertTrue($indexes->has('marriages_member_id_member_role_index'));
        $this->assertTrue($indexes->has('marriages_spouse_id_spouse_role_index'));

        $migration = require database_path(
            'migrations/2026_07_22_020000_add_person_gender_and_marriage_roles.php'
        );
        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'gender'));
        $this->assertTrue(Schema::hasColumn('marriages', 'member_role'));
    }

    public function test_model_casts_roles_and_projects_husband_from_either_storage_position(): void
    {
        $wife = $this->person(PersonGender::FEMALE);
        $husband = $this->person(PersonGender::MALE, false);
        $marriage = $this->marriage(
            $wife,
            $husband,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND
        )->fresh(['member', 'spouse']);

        $this->assertSame(PersonGender::FEMALE, $wife->fresh()->gender);
        $this->assertSame(MarriageRole::WIFE, $marriage->member_role);
        $this->assertSame(MarriageRole::HUSBAND, $marriage->spouse_role);
        $this->assertSame(MarriageRole::WIFE, $marriage->roleFor($wife));
        $this->assertSame(MarriageRole::HUSBAND, $husband->roleInMarriage($marriage));
        $this->assertSame($husband->user_id, $marriage->participantIdForRole(MarriageRole::HUSBAND));
        $this->assertSame('spouse', $marriage->participantPositionForRole(MarriageRole::HUSBAND));
        $this->assertTrue($marriage->hasComplementaryRoles());

        $projection = app(MarriageRoleService::class)->familyHeadProjection($marriage);
        $this->assertSame($husband->user_id, $projection['family_head_user_id']);
        $this->assertSame(MarriageRole::HUSBAND, $projection['family_head_role']);
        $this->assertSame('spouse', $projection['family_head_position']);
        $this->assertTrue($projection['family_head']->is($husband));

        $roles = app(MarriageRoleService::class);
        $roles->assertGenderCompatibleWithClassifiedMarriages($husband);
        $roles->assertGenderCompatibleWithClassifiedMarriages($wife, PersonGender::FEMALE);
        $roles->assertGenderCompatibleWithClassifiedMarriages($wife, null);

        try {
            $roles->assertGenderCompatibleWithClassifiedMarriages(
                $husband,
                PersonGender::FEMALE
            );
            $this->fail('Gender baru yang berlawanan dengan role seharusnya ditolak.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('marriage terklasifikasi', $exception->getMessage());
        }

        try {
            $roles->assertGenderCompatibleWithClassifiedMarriages(
                $wife,
                PersonGender::MALE
            );
            $this->fail('Gender baru yang berlawanan dengan role seharusnya ditolak.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('marriage terklasifikasi', $exception->getMessage());
        }
    }

    public function test_husband_can_have_multiple_wives_but_each_wife_has_only_one_husband(): void
    {
        $roles = app(MarriageRoleService::class);
        $husband = $this->person(PersonGender::MALE);
        $firstWife = $this->person(PersonGender::FEMALE);
        $secondWife = $this->person(PersonGender::FEMALE);
        $thirdWife = $this->person(PersonGender::FEMALE);

        $roles->assertAssignment(
            $firstWife,
            $husband,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND
        );
        $firstMarriage = $this->marriage(
            $firstWife,
            $husband,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND
        );

        $roles->assertAssignment(
            $secondWife,
            $husband,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND
        );
        $this->marriage(
            $secondWife,
            $husband,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND
        );

        $roles->assertAssignment(
            $husband,
            $thirdWife,
            MarriageRole::HUSBAND,
            MarriageRole::WIFE
        );
        $this->marriage(
            $husband,
            $thirdWife,
            MarriageRole::HUSBAND,
            MarriageRole::WIFE
        );

        $this->assertSame(
            3,
            $roles->queryForParticipantRole($husband, MarriageRole::HUSBAND)->count()
        );
        $this->assertSame(
            1,
            $firstWife->participatingMarriagesAsRoleQuery(MarriageRole::WIFE)->count()
        );

        $anotherHusband = $this->person(PersonGender::MALE);
        try {
            $roles->assertAssignment(
                $anotherHusband,
                $firstWife,
                MarriageRole::HUSBAND,
                MarriageRole::WIFE
            );
            $this->fail('Wife yang sudah menikah seharusnya ditolak.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('sudah mempunyai husband', $exception->getMessage());
        }

        $roles->assertAssignment(
            $firstWife,
            $husband,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND,
            $firstMarriage
        );
    }

    public function test_domain_rejects_unclassified_mismatched_self_and_duplicate_pairs(): void
    {
        $roles = app(MarriageRoleService::class);
        $male = $this->person(PersonGender::MALE);
        $female = $this->person(PersonGender::FEMALE);

        try {
            $roles->assertGenderMatchesRole($male, MarriageRole::WIFE);
            $this->fail('Gender-role mismatch seharusnya ditolak.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('tidak sesuai', $exception->getMessage());
        }

        $unclassifiedPerson = $this->person(null);
        $roles->assertGenderMatchesRole($unclassifiedPerson, MarriageRole::WIFE);
        $this->assertNull($unclassifiedPerson->gender);

        try {
            $roles->assertDistinctParticipants($male, $male);
            $this->fail('Self-pair seharusnya ditolak.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('user yang sama', $exception->getMessage());
        }

        $marriage = $this->marriage(
            $male,
            $female,
            MarriageRole::HUSBAND,
            MarriageRole::WIFE
        );
        try {
            $roles->assertPairDoesNotExist($female, $male);
            $this->fail('Inverse duplicate pair seharusnya ditolak.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('sudah mempunyai marriage', $exception->getMessage());
        }
        $roles->assertPairDoesNotExist($female, $male, $marriage);

        $legacySpouse = $this->person(PersonGender::FEMALE);
        Marriage::create([
            'member_id' => $male->user_id,
            'spouse_id' => $legacySpouse->user_id,
            'marriage_order' => 2,
            'member_role' => null,
            'spouse_role' => null,
        ]);
        try {
            $roles->assertParticipantHasNoUnclassifiedMarriage($legacySpouse);
            $this->fail('Unclassified legacy participation seharusnya ditolak.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('belum diklasifikasikan', $exception->getMessage());
        }

        $invalidRolePerson = $this->person(null);
        DB::table('marriages')->insert([
            'member_id' => $male->user_id,
            'spouse_id' => $invalidRolePerson->user_id,
            'marriage_order' => 3,
            'member_role' => MarriageRole::HUSBAND->value,
            'spouse_role' => 'unknown',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertTrue(
            $roles->queryUnclassifiedForParticipant($invalidRolePerson)->exists()
        );
    }

    public function test_explicit_roles_allow_null_gender_and_unknown_husband_projection(): void
    {
        $roles = app(MarriageRoleService::class);
        $wife = $this->person(null);

        $roles->assertAssignment(
            $wife,
            null,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND
        );
        $marriage = Marriage::create([
            'member_id' => $wife->user_id,
            'spouse_id' => null,
            'member_role' => MarriageRole::WIFE,
            'spouse_role' => MarriageRole::HUSBAND,
            'marriage_order' => 1,
            'source' => 'domain_test',
            'verification_status' => 'needs_review',
        ])->fresh('member');

        $projection = $roles->familyHeadProjection($marriage);

        $this->assertNull($projection['family_head_user_id']);
        $this->assertNull($projection['family_head']);
        $this->assertSame('spouse', $projection['family_head_position']);
        $this->assertSame(MarriageRole::HUSBAND, $projection['family_head_role']);
    }

    public function test_legacy_classification_can_progress_one_row_at_a_time_but_still_enforces_one_husband(): void
    {
        $roles = app(MarriageRoleService::class);
        $wife = $this->person(PersonGender::FEMALE);
        $firstHusband = $this->person(PersonGender::MALE, false);
        $secondHusband = $this->person(PersonGender::MALE, false);
        $first = Marriage::create([
            'member_id' => $wife->user_id,
            'spouse_id' => $firstHusband->user_id,
            'marriage_order' => 1,
        ]);
        $second = Marriage::create([
            'member_id' => $wife->user_id,
            'spouse_id' => $secondHusband->user_id,
            'marriage_order' => 2,
        ]);

        $roles->assertClassification(
            $wife,
            $firstHusband,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND,
            $first
        );
        $first->update([
            'member_role' => MarriageRole::WIFE,
            'spouse_role' => MarriageRole::HUSBAND,
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('sudah mempunyai husband');
        $roles->assertClassification(
            $wife,
            $secondHusband,
            MarriageRole::WIFE,
            MarriageRole::HUSBAND,
            $second
        );
    }

    private function person(?PersonGender $gender, bool $familyMember = true): User
    {
        return User::factory()->create([
            'gender' => $gender,
            'is_family_member' => $familyMember,
            'legacy_family_tree_id' => $familyMember
                ? (string) fake()->unique()->numberBetween(1000000, 9999999)
                : null,
        ]);
    }

    private function marriage(
        User $member,
        User $spouse,
        MarriageRole $memberRole,
        MarriageRole $spouseRole
    ): Marriage {
        $order = (int) Marriage::where('member_id', $member->user_id)->max('marriage_order') + 1;

        return Marriage::create([
            'member_id' => $member->user_id,
            'spouse_id' => $spouse->user_id,
            'member_role' => $memberRole,
            'spouse_role' => $spouseRole,
            'marriage_order' => $order,
            'source' => 'domain_test',
            'verification_status' => 'verified',
        ]);
    }
}
