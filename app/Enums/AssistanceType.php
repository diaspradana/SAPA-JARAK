<?php

namespace App\Enums;

enum AssistanceType: string
{
    case RTLH = 'RTLH';
    case DISABILITAS = 'DISABILITAS';

    public function label(): string
    {
        return match ($this) {
            self::RTLH => 'Rumah Tidak Layak Huni',
            self::DISABILITAS => 'Bantuan Disabilitas',
        };
    }
}
