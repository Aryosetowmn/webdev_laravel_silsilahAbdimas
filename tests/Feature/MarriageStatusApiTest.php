<?php

namespace Tests\Feature;

use App\Enums\MarriageRole;
use App\Enums\MarriageStatus;
use App\Models\Marriage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFamilyTreeFixtures;
use Tests\TestCase;

class MarriageStatusApiTest extends TestCase
{
    use BuildsFamilyTreeFixtures;
    use RefreshDatabase;

    public function test_marriage_create_defaults_status_to_married_and_allows_divorced(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'gender' => 'male',
        ]);
        $this->authenticateAs($member);

        $response = $this->postJson('/api/family-members/'.$member->user_id.'/marriages', [
            'spouse' => ['full_name' => 'Istri Pertama'],
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'married');

        $marriageId = $response->json('data.marriage_id');
        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $marriageId,
            'status' => 'married',
        ]);
    }

    public function test_update_marriage_can_set_status_to_divorced(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'gender' => 'male',
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => '1.0.1',
            'gender' => 'female',
            'is_family_member' => false,
        ]);
        $marriage = $this->createMarriageFixture($member, $spouse, 1);
        $this->authenticateAs($member);

        $this->putJson('/api/marriages/'.$marriage->marriage_id, [
            'status' => 'divorced',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'divorced');

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $marriage->marriage_id,
            'status' => 'divorced',
        ]);
    }

    public function test_update_marriage_can_toggle_status_back_to_married(): void
    {
        $member = $this->createPersonFixture([
            'family_tree_id' => '1',
            'legacy_family_tree_id' => '1',
            'gender' => 'female',
        ]);
        $spouse = $this->createPersonFixture([
            'family_tree_id' => '1.0.1',
            'legacy_family_tree_id' => '1.0.1',
            'gender' => 'male',
            'is_family_member' => false,
        ]);
        $marriage = $this->createMarriageFixture($member, $spouse, 1);
        $marriage->update(['status' => 'divorced']);
        $this->authenticateAs($member);

        $this->putJson('/api/marriages/'.$marriage->marriage_id, [
            'status' => 'married',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'married');

        $this->assertDatabaseHas('marriages', [
            'marriage_id' => $marriage->marriage_id,
            'status' => 'married',
        ]);
    }
}
