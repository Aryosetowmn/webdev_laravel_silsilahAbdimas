<?php

namespace App\Enums;

enum ParentChildRelationshipType: string
{
    case BIOLOGICAL = 'biological';
    case ADOPTED = 'adopted';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $type): string => $type->value,
            self::cases()
        );
    }
}
