<?php

namespace Tests\Unit;

use App\Enums\MarriageRole;
use App\Enums\PersonGender;
use PHPUnit\Framework\TestCase;

class MarriageRoleEnumTest extends TestCase
{
    public function test_marriage_roles_are_strictly_complementary(): void
    {
        $this->assertSame(MarriageRole::WIFE, MarriageRole::HUSBAND->opposite());
        $this->assertSame(MarriageRole::HUSBAND, MarriageRole::WIFE->opposite());
        $this->assertSame(
            MarriageRole::HUSBAND,
            MarriageRole::HUSBAND->opposite()->opposite()
        );
        $this->assertSame(['husband', 'wife'], MarriageRole::values());
    }

    public function test_person_gender_has_no_unknown_domain_value(): void
    {
        $this->assertSame(['male', 'female'], PersonGender::values());
        $this->assertCount(2, PersonGender::cases());
    }
}
