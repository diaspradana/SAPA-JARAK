<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\AdminInvitationCodeService;
use Illuminate\Console\Command;

class IssueStaffInvitationCode extends Command
{
    protected $signature = 'app:issue-staff-invitation {role : Role admin or kasun} {--hamlet-id= : Required for role kasun} {--expires-in-hours=24 : Expiry from 1 to 168 hours}';

    protected $description = 'Create a one-time, role-bound staff invitation code.';

    public function handle(AdminInvitationCodeService $invitationCodes): int
    {
        $role = (string) $this->argument('role');
        $hamletId = $this->option('hamlet-id') !== null
            ? (int) $this->option('hamlet-id')
            : null;
        $expiresInHours = (int) $this->option('expires-in-hours');

        try {
            $invitation = $invitationCodes->issue($role, $expiresInHours, $hamletId);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->error($exception->validator->errors()->first());
            return self::FAILURE;
        }

        AuditLog::create([
            'actor_name' => 'Server administrator',
            'action' => 'STAFF_INVITATION_CODE_ISSUED',
            'entity_type' => Setting::class,
            'new_values' => [
                'role' => $invitation['role'],
                'hamlet_id' => $invitation['hamlet_id'],
                'expires_at' => $invitation['expires_at'],
            ],
        ]);

        $this->line('Kode undangan (ditampilkan satu kali): ' . $invitation['code']);
        $this->line('Role: ' . $invitation['role']);
        if ($invitation['hamlet_id'] !== null) {
            $this->line('Dusun ID: ' . $invitation['hamlet_id']);
        }
        $this->line('Berlaku sampai: ' . $invitation['expires_at']);

        return self::SUCCESS;
    }
}
