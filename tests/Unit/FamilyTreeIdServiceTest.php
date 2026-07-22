<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\FamilyTreeIdService;
use PHPUnit\Framework\TestCase;

class FamilyTreeIdServiceTest extends TestCase
{
    private FamilyTreeIdService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new FamilyTreeIdService;
    }

    public function test_it_builds_contextual_spouse_ids_without_changing_level(): void
    {
        $person = $this->person('1.1', 2);

        $this->assertSame('1.1.0.1', $this->service->spouseId($person, 1));
        $this->assertSame('1.1.0.2', $this->service->spouseId($person, 2));
        $this->assertSame(2, $person->level);
    }

    public function test_first_marriage_uses_the_same_canonical_pattern_as_every_other_marriage(): void
    {
        $root = $this->person('1', 1);

        $this->assertSame('1.1.1', $this->service->childId($root, 1, 1));
        $this->assertSame('1.1.2', $this->service->childId($root, 1, 2));
    }

    public function test_second_root_marriage_uses_marriage_segment_to_avoid_collision(): void
    {
        $root = $this->person('1', 1);

        $firstMarriageSecondChild = $this->service->childId($root, 1, 2);
        $secondMarriageFirstChild = $this->service->childId($root, 2, 1);

        $this->assertSame('1.1.2', $firstMarriageSecondChild);
        $this->assertSame('1.2.1', $secondMarriageFirstChild);
        $this->assertNotSame($firstMarriageSecondChild, $secondMarriageFirstChild);
    }

    public function test_non_root_child_id_contains_marriage_and_child_order(): void
    {
        $parent = $this->person('1.1', 2);

        $this->assertSame('1.1.1.1', $this->service->childId($parent, 1, 1));
        $this->assertSame('1.1.2.3', $this->service->childId($parent, 2, 3));
    }

    public function test_adoption_branch_uses_a_distinct_lowercase_namespace(): void
    {
        $parent = $this->person('1.1.1', 2);

        $this->assertSame('1.1.1.a.1', $this->service->adoptionId($parent, 1));
        $this->assertSame('1.1.1.a.12', $this->service->adoptionId($parent, 12));
    }

    private function person(string $familyTreeId, int $level): User
    {
        $person = new User;
        $person->family_tree_id = $familyTreeId;
        $person->level = $level;

        return $person;
    }
}
