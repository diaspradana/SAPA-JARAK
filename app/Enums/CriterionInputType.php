<?php

namespace App\Enums;

enum CriterionInputType: string
{
    case BOOLEAN = 'boolean';
    case SELECT = 'select';
    case TEXT = 'text';

    public function label(): string
    {
        return match ($this) {
            self::BOOLEAN => 'Ya/Tidak',
            self::SELECT => 'Pilihan',
            self::TEXT => 'Teks',
        };
    }
}
