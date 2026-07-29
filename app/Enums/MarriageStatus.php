<?php

namespace App\Enums;

enum MarriageStatus: string
{
    case MARRIED = 'married';
    case DIVORCED = 'divorced';

    public function label(): string
    {
        return match ($this) {
            self::MARRIED => 'Menikah',
            self::DIVORCED => 'Cerai',
        };
    }
}
