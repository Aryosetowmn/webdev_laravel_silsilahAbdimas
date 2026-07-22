<?php

namespace Tests\Feature;

use App\Enums\MarriageRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class PersonGenderApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_gender_is_optional_and_consistent_across_profile_child_member_and_export(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'ROOT GENDER',
        ]);
        $this->authenticateAs($root);

        $this->patchJson('/api/profile', ['gender' => 'male'])
            ->assertOk()
            ->assertJsonPath('data.user_id', $root->user_id)
            ->assertJsonPath('data.gender', 'male');
        $this->assertDatabaseHas('users', [
            'user_id' => $root->user_id,
            'gender' => 'male',
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);

        $this->patchJson('/api/profile', ['gender' => 'unknown'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('gender');

        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'level' => 1,
            'is_family_member' => false,
            'full_name' => 'PASANGAN ROOT GENDER',
            'gender' => 'female',
        ]);
        $marriage = $this->createMarriageFixture($root, $spouse, 1);

        $childResponse = $this->postJson('/api/family-members/'.$root->user_id.'/children', [
            'relationship_type' => 'biological',
            'marriage_id' => $marriage->marriage_id,
            'full_name' => 'ANAK GENDER',
            'gender' => 'female',
        ])
            ->assertCreated()
            ->assertJsonPath('data.gender', 'female');
        $childId = (int) $childResponse->json('data.user_id');

        $this->patchJson('/api/family-members/'.$childId, ['gender' => null])
            ->assertOk()
            ->assertJsonPath('data.user_id', $childId)
            ->assertJsonPath('data.gender', null);

        $this->patchJson('/api/family-members/'.$childId, ['gender' => 'unknown'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('gender');

        Excel::fake();
        $this->get('/api/export-users')->assertOk();

        Excel::assertDownloaded(
            'silsilah-member-'.$root->user_id.'.xlsx',
            function ($export) use ($root, $childId): bool {
                $rowsByUserTreeId = collect($export->array())->keyBy(0);

                return $rowsByUserTreeId->get('1')[9] === 'male'
                    && $rowsByUserTreeId->get('1.1.1')[9] === null
                    && $root->user_id !== $childId;
            }
        );
    }

    public function test_profile_gender_update_rolls_back_when_it_conflicts_with_a_classified_role_and_allows_null(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'ROOT ORIGINAL',
            'gender' => 'male',
            'address' => 'Alamat lama',
            'source' => 'pdf',
            'verification_status' => 'verified',
        ]);
        $wife = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'level' => 1,
            'is_family_member' => false,
            'full_name' => 'ISTRI ROOT',
            'gender' => 'female',
        ]);
        $marriage = $this->createMarriageFixture($root, $wife, 1);
        $marriage->update([
            'member_role' => MarriageRole::HUSBAND,
            'spouse_role' => MarriageRole::WIFE,
        ]);
        $this->authenticateAs($root);

        $this->patchJson('/api/profile', [
            'gender' => 'female',
            'full_name' => 'NAMA YANG HARUS DIBATALKAN',
            'address' => 'Alamat yang harus dibatalkan',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('gender');

        $this->assertDatabaseHas('users', [
            'user_id' => $root->user_id,
            'full_name' => 'ROOT ORIGINAL',
            'gender' => 'male',
            'address' => 'Alamat lama',
            'source' => 'pdf',
            'verification_status' => 'verified',
        ]);

        $this->patchJson('/api/profile', [
            'gender' => null,
            'address' => 'Alamat setelah gender dikosongkan',
        ])
            ->assertOk()
            ->assertJsonPath('data.gender', null)
            ->assertJsonPath('data.address', 'Alamat setelah gender dikosongkan');

        $this->assertDatabaseHas('users', [
            'user_id' => $root->user_id,
            'gender' => null,
            'address' => 'Alamat setelah gender dikosongkan',
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);
    }

    public function test_family_member_gender_update_rolls_back_when_it_conflicts_with_a_classified_role_and_allows_null(): void
    {
        $root = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'level' => 1,
            'full_name' => 'ROOT FAMILY',
            'gender' => 'male',
        ]);
        $rootSpouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => null,
            'level' => 1,
            'is_family_member' => false,
            'full_name' => 'PASANGAN ROOT FAMILY',
            'gender' => 'female',
        ]);
        $rootMarriage = $this->createMarriageFixture($root, $rootSpouse, 1);

        $daughter = $this->createPersonFixture([
            'family_tree_id' => '1.1.1',
            'legacy_family_tree_id' => '1.1',
            'parent_id' => $root->user_id,
            'parent_marriage_id' => $rootMarriage->marriage_id,
            'child_order' => 1,
            'level' => 2,
            'full_name' => 'ANAK ORIGINAL',
            'gender' => 'female',
            'address' => 'Alamat anak lama',
            'source' => 'pdf',
            'verification_status' => 'verified',
        ]);
        $this->createParentChildRelationFixture($root, $daughter, $rootMarriage, 1);

        $daughterHusband = $this->createPersonFixture([
            'family_tree_id' => '1.1.1.0.1',
            'legacy_family_tree_id' => null,
            'level' => 2,
            'is_family_member' => false,
            'full_name' => 'SUAMI ANAK',
            'gender' => 'male',
        ]);
        $daughterMarriage = $this->createMarriageFixture($daughter, $daughterHusband, 1);
        $daughterMarriage->update([
            'member_role' => MarriageRole::WIFE,
            'spouse_role' => MarriageRole::HUSBAND,
        ]);
        $this->authenticateAs($root);

        $this->patchJson('/api/family-members/'.$daughter->user_id, [
            'gender' => 'male',
            'full_name' => 'NAMA ANAK YANG HARUS DIBATALKAN',
            'address' => 'Alamat anak yang harus dibatalkan',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('gender');

        $this->assertDatabaseHas('users', [
            'user_id' => $daughter->user_id,
            'full_name' => 'ANAK ORIGINAL',
            'gender' => 'female',
            'address' => 'Alamat anak lama',
            'source' => 'pdf',
            'verification_status' => 'verified',
        ]);

        $this->patchJson('/api/family-members/'.$daughter->user_id, [
            'gender' => null,
            'address' => 'Alamat anak setelah gender dikosongkan',
        ])
            ->assertOk()
            ->assertJsonPath('data.gender', null)
            ->assertJsonPath('data.address', 'Alamat anak setelah gender dikosongkan');

        $this->assertDatabaseHas('users', [
            'user_id' => $daughter->user_id,
            'gender' => null,
            'address' => 'Alamat anak setelah gender dikosongkan',
            'source' => 'user_input',
            'verification_status' => 'unverified',
        ]);
    }
}
