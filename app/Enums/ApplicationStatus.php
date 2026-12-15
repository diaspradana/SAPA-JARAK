<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case SUBMITTED = 'SUBMITTED';
    case SURVEYED = 'SURVEYED';
    case NEEDS_COMPLETION = 'NEEDS_COMPLETION';
    case VERIFIED = 'VERIFIED';
    case FORWARDED = 'FORWARDED';
    case REJECTED = 'REJECTED';

    public function label(): string
    {
        return match ($this) {
            self::SUBMITTED => 'Diajukan',
            self::SURVEYED => 'Sudah disurvei',
            self::NEEDS_COMPLETION => 'Perlu dilengkapi',
            self::VERIFIED => 'Terverifikasi',
            self::FORWARDED => 'Diteruskan ke dinas',
            self::REJECTED => 'Ditolak',
        };
    }
}
