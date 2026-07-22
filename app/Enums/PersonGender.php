<?php

namespace App\Enums;

enum PersonGender: string
{
    case MALE = 'male';
    case FEMALE = 'female';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $gender): string => $gender->value,
            self::cases()
        );
    }
}
