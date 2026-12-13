<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Hamlet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminInvitationCodeService
{
    public const SETTING_KEY = 'admin_registration_code';

    public function hasExistingAdmin(): bool
    {
        return User::query()->where('role', 'admin')->exists();
    }

    /**
     * The plaintext is returned only once to the authenticated issuer.
     *
     * @return array{code: string, role: string, hamlet_id: ?int, expires_at: string}
     */
    public function issue(string $role, int $expiresInHours = 24, ?int $hamletId = null): array
    {
        if (!in_array($role, ['admin', 'kasun'], true)) {
            throw ValidationException::withMessages([
                'role' => 'Role invitation tidak valid.',
            ]);
        }

        if ($role === 'admin' && $hamletId !== null) {
            throw ValidationException::withMessages([
                'hamlet_id' => 'Undangan admin tidak dikaitkan dengan dusun.',
            ]);
        }

        if ($role === 'kasun' && (
            $hamletId === null
            || !Hamlet::query()->whereKey($hamletId)->where('status', 'active')->exists()
        )) {
            throw ValidationException::withMessages([
                'hamlet_id' => 'Undangan Kasun harus dikaitkan dengan dusun aktif.',
            ]);
        }

        if ($expiresInHours < 1 || $expiresInHours > 168) {
            throw ValidationException::withMessages([
                'expires_in_hours' => 'Masa berlaku kode harus antara 1 sampai 168 jam.',
            ]);
        }

        $code = $this->generateRandomCode();
        $expiresAt = now()->addHours($expiresInHours);
        $payload = [
            'version' => 1,
            'hash' => $this->hashCode($code),
            'role' => $role,
            'hamlet_id' => $hamletId,
            'expires_at' => $expiresAt->toISOString(),
            'used_at' => null,
        ];

        DB::transaction(function () use ($payload): void {
            Setting::query()
                ->where('key', self::SETTING_KEY)
                ->lockForUpdate()
                ->first();

            Setting::set(
                self::SETTING_KEY,
                json_encode($payload, JSON_THROW_ON_ERROR),
                'security',
                'string',
                'Invitation code petugas tersimpan dalam bentuk hash'
            );
        });

        return [
            'code' => $code,
            'role' => $role,
            'hamlet_id' => $hamletId,
            'expires_at' => $expiresAt->toISOString(),
        ];
    }

    /**
     * Must be called inside the account-creation transaction.
     */
    public function consume(string $code, string $requestedRole, ?int $requestedHamletId = null): bool
    {
        $setting = Setting::query()
            ->where('key', self::SETTING_KEY)
            ->lockForUpdate()
            ->first();

        $payload = $this->decode($setting?->value);
        if ($payload === null) {
            return false;
        }

        $expiresAt = strtotime((string) ($payload['expires_at'] ?? ''));
        if (
            !is_string($payload['hash'] ?? null)
            || !is_string($payload['role'] ?? null)
            || !is_string($payload['used_at'] ?? null) && ($payload['used_at'] ?? null) !== null
            || $expiresAt === false
            || $expiresAt <= now()->timestamp
            || $payload['used_at'] !== null
            || !hash_equals($payload['role'], $requestedRole)
            || ($payload['hamlet_id'] ?? null) !== $requestedHamletId
            || !hash_equals($payload['hash'], $this->hashCode($code))
        ) {
            return false;
        }

        $hasAdmin = User::query()->where('role', 'admin')->lockForUpdate()->exists();
        if (!$hasAdmin && $requestedRole !== 'admin') {
            return false;
        }

        $payload['used_at'] = now()->toISOString();
        $setting->value = json_encode($payload, JSON_THROW_ON_ERROR);
        $setting->type = 'string';
        $setting->save();

        return true;
    }

    /**
     * Never returns the stored hash or plaintext code.
     *
     * @return array{role: ?string, hamlet_id: ?int, expires_at: ?string, used: bool, active: bool}
     */
    public function metadata(): array
    {
        $setting = Setting::query()->where('key', self::SETTING_KEY)->first();
        $payload = $this->decode($setting?->value);
        if ($payload === null) {
            return [
                'role' => null,
                'hamlet_id' => null,
                'expires_at' => null,
                'used' => false,
                'active' => false,
            ];
        }

        $expiresAt = strtotime((string) ($payload['expires_at'] ?? ''));
        $used = ($payload['used_at'] ?? null) !== null;

        return [
            'role' => is_string($payload['role'] ?? null) ? $payload['role'] : null,
            'hamlet_id' => isset($payload['hamlet_id']) ? (int) $payload['hamlet_id'] : null,
            'expires_at' => is_string($payload['expires_at'] ?? null) ? $payload['expires_at'] : null,
            'used' => $used,
            'active' => !$used && $expiresAt !== false && $expiresAt > now()->timestamp,
        ];
    }

    private function decode(?string $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        $payload = json_decode($value, true);
        if (!is_array($payload) || ($payload['version'] ?? null) !== 1) {
            return null;
        }

        return $payload;
    }

    private function hashCode(string $code): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new \RuntimeException('APP_KEY harus dikonfigurasi untuk membuat invitation code.');
        }

        return hash_hmac('sha256', strtoupper(trim($code)), $key);
    }

    private function generateRandomCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $maxIndex = strlen($alphabet) - 1;
        $part1 = '';
        $part2 = '';

        for ($i = 0; $i < 4; $i++) {
            $part1 .= $alphabet[random_int(0, $maxIndex)];
            $part2 .= $alphabet[random_int(0, $maxIndex)];
        }

        return "STAFF-{$part1}-{$part2}";
    }
}
