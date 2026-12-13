<?php

namespace App\Enums;

enum DinasStatus: string
{
    case NONE = 'NONE';
    case RECEIVED = 'RECEIVED';
    case IN_PROCESS = 'IN_PROCESS';
    case APPROVED = 'APPROVED';
    case REJECTED = 'REJECTED';

    public function label(): string
    {
        return match ($this) {
            self::NONE => 'Belum ada tanggapan',
            self::RECEIVED => 'Diterima',
            self::IN_PROCESS => 'Sedang diproses',
            self::APPROVED => 'Disetujui',
            self::REJECTED => 'Ditolak',
        };
    }
}
