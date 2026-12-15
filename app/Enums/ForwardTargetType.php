<?php

namespace App\Enums;

enum ForwardTargetType: string
{
    case RTLH = 'RTLH';
    case DISABILITAS = 'DISABILITAS';
    case BOTH = 'BOTH';

    public function label(): string
    {
        return match ($this) {
            self::RTLH => 'Rumah Tidak Layak Huni',
            self::DISABILITAS => 'Bantuan Disabilitas',
            self::BOTH => 'Semua jenis bantuan',
        };
    }
}
