<?php

namespace App\Enums;

enum SentVia: string
{
    case EMAIL = 'EMAIL';
    case MANUAL = 'MANUAL';

    public function label(): string
    {
        return match ($this) {
            self::EMAIL => 'Email',
            self::MANUAL => 'Manual',
        };
    }
}
