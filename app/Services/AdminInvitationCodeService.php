<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;

class AdminInvitationCodeService
{
    public const SETTING_KEY = 'admin_registration_code';

    /**
     * Check whether at least one administrator account already exists.
     */
    public function hasExistingAdmin(): bool
    {
        return User::where('role', 'admin')->exists();
    }

    /**
     * Get the currently active administrator invitation code (DB setting first, then .env fallback).
     */
    public function getActiveCode(): string
    {
        $dbCode = trim((string) Setting::get(self::SETTING_KEY, ''));
        if ($dbCode !== '') {
            return $dbCode;
        }

        return trim((string) config('services.admin_registration_code', ''));
    }

    /**
     * Get metadata for the active invitation code, generating one if none exists yet.
     */
    public function getOrInitializeForAdmin(): array
    {
        $setting = Setting::where('key', self::SETTING_KEY)->first();
        $code = $this->getActiveCode();

        if ($code === '') {
            return $this->regenerate();
        }

        return [
            'code' => $code,
            'source' => $setting && trim((string) $setting->value) !== '' ? 'database' : 'env',
            'updated_at' => $setting?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Ensure an invitation code exists after the first administrator registers.
     */
    public function ensureCodeAfterFirstAdmin(): void
    {
        if ($this->getActiveCode() === '') {
            $this->regenerate();
        }
    }

    /**
     * Generate and persist a new random administrator invitation code.
     */
    public function regenerate(): array
    {
        $code = $this->generateRandomCode();
        $setting = Setting::set(
            self::SETTING_KEY,
            $code,
            'security',
            'string',
            'Kode undangan acak untuk pendaftaran Admin Desa berikutnya'
        );

        return [
            'code' => $code,
            'source' => 'database',
            'updated_at' => $setting->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Generate a cryptographically random code formatted as ADM-XXXX-XXXX.
     */
    protected function generateRandomCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIndex = strlen($alphabet) - 1;
        $part1 = '';
        $part2 = '';

        for ($i = 0; $i < 4; $i++) {
            $part1 .= $alphabet[random_int(0, $maxIndex)];
            $part2 .= $alphabet[random_int(0, $maxIndex)];
        }

        return "ADM-{$part1}-{$part2}";
    }
}
