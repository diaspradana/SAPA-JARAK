<?php

namespace App\Enums;

enum Recommendation: string
{
    case LAYAK_DITERUSKAN = 'LAYAK_DITERUSKAN';
    case PERLU_DILENGKAPI = 'PERLU_DILENGKAPI';
    case TIDAK_LAYAK = 'TIDAK_LAYAK';

    public function label(): string
    {
        return match ($this) {
            self::LAYAK_DITERUSKAN => 'Layak diteruskan',
            self::PERLU_DILENGKAPI => 'Perlu dilengkapi',
            self::TIDAK_LAYAK => 'Tidak layak',
        };
    }
}
