<?php

namespace App\Enums;

enum MarriageRole: string
{
    case HUSBAND = 'husband';
    case WIFE = 'wife';

    public function opposite(): self
    {
        return match ($this) {
            self::HUSBAND => self::WIFE,
            self::WIFE => self::HUSBAND,
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $role): string => $role->value,
            self::cases()
        );
    }
}
