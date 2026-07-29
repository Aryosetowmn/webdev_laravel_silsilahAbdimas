<?php

namespace Tests\Feature;

use App\Models\Marriage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class MarriageRoleApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_marriage_create_projects_husband_and_wife_roles_from_the_target_member_perspective(): void
    {
        $husband = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-HUSBAND',
            'full_name' => 'Suami Inti',
            'gender' => 'male',
        ]);
        $this->authenticateAs($husband);

        $husbandResponse = $this->postJson('/api/family-members/'.$husband->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse' => [
                'full_name' => 'Istri Eksternal',
                'gender' => 'female',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.member_id', $husband->user_id)
            ->assertJsonPath('data.member.user_id', $husband->user_id)
            ->assertJsonPath('data.member.gender', 'male')
            ->assertJsonPath('data.member_role', 'husband')
            ->assertJsonPath('data.spouse_role', 'wife')
            ->assertJsonPath('data.spouse.gender', 'female')
            ->assertJsonPath('data.is_role_classified', true)
            ->assertJsonPath('data.family_head_position', 'member')
            ->assertJsonPath('data.family_head_user_id', $husband->user_id);

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $husbandResponse->json('data.marriage_id'),
            'member_id' => $husband->user_id,
            'member_role' => 'husband',
            'spouse_role' => 'wife',
        ]);

        $wife = $this->createPersonFixture([
            'family_tree_id' => '2',
            'legacy_family_tree_id' => 'NIT-WIFE',
            'full_name' => 'Istri Inti',
            'gender' => 'female',
        ]);
        $this->authenticateAs($wife);

        $wifeResponse = $this->postJson('/api/family-members/'.$wife->user_id.'/marriages', [
            'member_role' => 'wife',
            'spouse' => [
                'full_name' => 'Suami Eksternal',
                'gender' => 'male',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.member_id', $wife->user_id)
            ->assertJsonPath('data.member.user_id', $wife->user_id)
            ->assertJsonPath('data.member_role', 'wife')
            ->assertJsonPath('data.spouse_role', 'husband')
            ->assertJsonPath('data.is_role_classified', true)
            ->assertJsonPath('data.family_head_position', 'spouse');

        $this->assertSame(
            $wifeResponse->json('data.spouse.user_id'),
            $wifeResponse->json('data.family_head_user_id')
        );
    }

    public function test_explicit_role_allows_null_gender_for_both_participants(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-UNKNOWN-GENDER',
            'gender' => null,
        ]);
        $this->authenticateAs($member);

        $response = $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'member_role' => 'wife',
            'spouse' => [
                'full_name' => 'Pasangan Tanpa Data Gender',
                'gender' => null,
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.member.gender', null)
            ->assertJsonPath('data.spouse.gender', null)
            ->assertJsonPath('data.member_role', 'wife')
            ->assertJsonPath('data.spouse_role', 'husband');

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $response->json('data.marriage_id'),
            'member_role' => 'wife',
            'spouse_role' => 'husband',
        ]);
    }

    public function test_marriage_create_rejects_known_gender_that_contradicts_member_role(): void
    {
        $male = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-MALE',
            'gender' => 'male',
        ]);
        $this->authenticateAs($male);

        $this->postJson('/api/family-members/'.$male->user_id.'/marriages', [
            'member_role' => 'wife',
            'spouse' => [
                'full_name' => 'Tidak Tersimpan Satu',
                'gender' => 'male',
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_role');

        $female = $this->createPersonFixture([
            'family_tree_id' => '2',
            'legacy_family_tree_id' => 'NIT-FEMALE',
            'gender' => 'female',
        ]);
        $this->authenticateAs($female);

        $this->postJson('/api/family-members/'.$female->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse' => [
                'full_name' => 'Tidak Tersimpan Dua',
                'gender' => 'female',
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_role');

        $this->assertDatabaseCount('marriages', 0);
        $this->assertDatabaseMissing('users', ['full_name' => 'Tidak Tersimpan Satu']);
        $this->assertDatabaseMissing('users', ['full_name' => 'Tidak Tersimpan Dua']);
    }

    public function test_runtime_marriage_requires_valid_member_role_and_rejects_spouse_gender_mismatch(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-ROLE-VALIDATION',
            'gender' => 'male',
        ]);
        $this->authenticateAs($member);

        $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'spouse' => ['full_name' => 'Dengan Role Otomatis'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.member_role', 'husband');

        $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'member_role' => 'unknown',
            'spouse' => ['full_name' => 'Role Ilegal'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_role');

        $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse' => [
                'full_name' => 'Gender Pasangan Bertentangan',
                'gender' => 'male',
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('spouse.gender');

        $this->assertDatabaseCount('marriages', 1);
        $this->assertDatabaseMissing('users', ['full_name' => 'Gender Pasangan Bertentangan']);
    }

    public function test_runtime_marriage_is_blocked_until_legacy_participation_is_classified(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-LEGACY-BLOCK',
            'gender' => null,
        ]);
        $legacySpouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $legacy = $this->createMarriageFixture($member, $legacySpouse, 1);
        $this->authenticateAs($member);

        $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse' => ['full_name' => 'Ditolak Sebelum Kurasi'],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_role');

        $this->assertDatabaseCount('marriages', 1);
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $legacy->marriage_id,
            'member_role' => null,
            'spouse_role' => null,
        ]);
        $this->assertDatabaseMissing('users', ['full_name' => 'Ditolak Sebelum Kurasi']);
    }

    public function test_wife_cannot_have_a_second_husband_when_first_wife_role_is_stored_in_spouse_position(): void
    {
        $wife = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-WIFE-CROSS-POSITION',
            'gender' => 'female',
        ]);
        $firstHusband = $this->createPersonFixture([
            'family_tree_id' => '2',
            'legacy_family_tree_id' => 'NIT-FIRST-HUSBAND',
            'gender' => 'male',
        ]);
        $firstMarriage = $this->classifiedMarriage(
            $firstHusband,
            $wife,
            'husband',
            'wife'
        );
        $this->authenticateAs($wife);

        $this->postJson('/api/family-members/'.$wife->user_id.'/marriages', [
            'member_role' => 'wife',
            'spouse' => [
                'full_name' => 'Suami Kedua Ditolak',
                'gender' => 'male',
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_role');

        $this->assertDatabaseCount('marriages', 1);
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $firstMarriage->marriage_id,
            'member_id' => $firstHusband->user_id,
            'spouse_id' => $wife->user_id,
            'member_role' => 'husband',
            'spouse_role' => 'wife',
        ]);
        $this->assertDatabaseMissing('users', ['full_name' => 'Suami Kedua Ditolak']);
    }

    public function test_husband_can_have_a_second_wife_when_first_husband_role_is_stored_in_spouse_position(): void
    {
        $husband = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-HUSBAND-CROSS-POSITION',
            'gender' => 'male',
        ]);
        $firstWife = $this->createPersonFixture([
            'family_tree_id' => '2',
            'legacy_family_tree_id' => 'NIT-FIRST-WIFE',
            'gender' => 'female',
        ]);
        $this->classifiedMarriage($firstWife, $husband, 'wife', 'husband');
        $this->authenticateAs($husband);

        $response = $this->postJson('/api/family-members/'.$husband->user_id.'/marriages', [
            'member_role' => 'husband',
            'spouse' => [
                'full_name' => 'Istri Kedua Diizinkan',
                'gender' => 'female',
            ],
        ])
            ->assertCreated()
            ->assertJsonPath('data.member_role', 'husband')
            ->assertJsonPath('data.spouse_role', 'wife')
            ->assertJsonPath('data.family_head_user_id', $husband->user_id);

        $this->assertDatabaseCount('marriages', 2);
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $response->json('data.marriage_id'),
            'member_id' => $husband->user_id,
            'member_role' => 'husband',
            'spouse_role' => 'wife',
        ]);
    }

    public function test_legacy_unclassified_marriage_is_readable_and_can_be_classified_without_changing_structural_ids(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => 'NIT-LEGACY-MEMBER',
            'level' => 2,
            'gender' => null,
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.1.0.1',
            'legacy_family_tree_id' => null,
            'level' => 2,
            'is_family_member' => false,
            'gender' => null,
        ]);
        $marriage = $this->createMarriageFixture($member, $spouse, 1);
        $this->authenticateAs($member);

        $this->getJson('/api/family-members/'.$member->user_id.'/marriages')
            ->assertOk()
            ->assertJsonPath('data.0.member_role', null)
            ->assertJsonPath('data.0.spouse_role', null)
            ->assertJsonPath('data.0.is_role_classified', false)
            ->assertJsonPath('data.0.family_head_position', null)
            ->assertJsonPath('data.0.family_head_user_id', null);

        $this->getJson('/api/marriages/'.$marriage->marriage_id)
            ->assertOk()
            ->assertJsonPath('data.is_role_classified', false);

        $this->patchJson('/api/marriages/'.$marriage->marriage_id, [
            'member_role' => 'husband',
        ])
            ->assertOk()
            ->assertJsonPath('data.member_role', 'husband')
            ->assertJsonPath('data.spouse_role', 'wife')
            ->assertJsonPath('data.is_role_classified', true)
            ->assertJsonPath('data.family_head_position', 'member')
            ->assertJsonPath('data.family_head_user_id', $member->user_id)
            ->assertJsonPath('data.member.family_tree_id', '1.1')
            ->assertJsonPath('data.spouse.family_tree_id', '1.1.0.1');

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $marriage->marriage_id,
            'member_id' => $member->user_id,
            'spouse_id' => $spouse->user_id,
            'member_role' => 'husband',
            'spouse_role' => 'wife',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $member->user_id,
            'family_tree_id' => '1.1',
            'legacy_family_tree_id' => 'NIT-LEGACY-MEMBER',
        ]);
        $this->assertDatabaseHas('users', [
            'user_id' => $spouse->user_id,
            'family_tree_id' => '1.1.0.1',
        ]);

        $this->patchJson('/api/marriages/'.$marriage->marriage_id, [
            'member_role' => 'wife',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('member_role');

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $marriage->marriage_id,
            'member_id' => $member->user_id,
            'member_role' => 'husband',
            'spouse_role' => 'wife',
        ]);
    }

    public function test_client_cannot_submit_spouse_role_or_computed_family_head_fields(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-READ-ONLY-ROLE-FIELDS',
        ]);
        $this->authenticateAs($member);
        $computedFields = [
            'spouse_role' => 'wife',
            'family_head_user_id' => $member->user_id,
            'family_head_position' => 'member',
            'is_role_classified' => true,
        ];

        $this->postJson('/api/family-members/'.$member->user_id.'/marriages', array_merge([
            'member_role' => 'husband',
            'spouse' => ['full_name' => 'Tidak Dibuat'],
        ], $computedFields))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(array_keys($computedFields));

        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'is_family_member' => false,
        ]);
        $marriage = $this->classifiedMarriage($member, $spouse, 'husband', 'wife');

        $this->patchJson('/api/marriages/'.$marriage->marriage_id, array_merge([
            'member_role' => 'husband',
        ], $computedFields))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(array_keys($computedFields));

        $this->assertDatabaseCount('marriages', 1);
    }

    public function test_unknown_husband_keeps_classification_but_returns_null_family_head_id(): void
    {
        $wife = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => 'NIT-WIFE-UNKNOWN-HUSBAND',
            'gender' => 'female',
        ]);
        $this->authenticateAs($wife);

        $response = $this->postJson('/api/family-members/'.$wife->user_id.'/marriages', [
            'member_role' => 'wife',
            'spouse_unknown' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.member_role', 'wife')
            ->assertJsonPath('data.spouse_role', 'husband')
            ->assertJsonPath('data.is_role_classified', true)
            ->assertJsonPath('data.spouse', null)
            ->assertJsonPath('data.family_head_position', 'spouse')
            ->assertJsonPath('data.family_head_user_id', null);

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $response->json('data.marriage_id'),
            'member_id' => $wife->user_id,
            'spouse_id' => null,
            'member_role' => 'wife',
            'spouse_role' => 'husband',
        ]);

        $this->getJson('/api/marriages/'.$response->json('data.marriage_id'))
            ->assertOk()
            ->assertJsonPath('data.is_role_classified', true)
            ->assertJsonPath('data.family_head_user_id', null);
    }

    private function classifiedMarriage(
        User $member,
        User $spouse,
        string $memberRole,
        string $spouseRole
    ): Marriage {
        $order = (int) Marriage::query()
            ->where('member_id', $member->user_id)
            ->max('marriage_order') + 1;

        return Marriage::create([
            'member_id' => $member->user_id,
            'spouse_id' => $spouse->user_id,
            'member_role' => $memberRole,
            'spouse_role' => $spouseRole,
            'marriage_order' => $order,
            'source' => 'test_fixture',
            'verification_status' => 'verified',
        ]);
    }
}
