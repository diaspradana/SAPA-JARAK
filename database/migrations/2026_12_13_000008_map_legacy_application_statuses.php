<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private const STATUS_MAP = [
        'WAITING_KASUN_VERIFICATION' => 'SUBMITTED',
        'KASUN_VERIFICATION' => 'SUBMITTED',
        'RETURNED_WITH_NOTES' => 'NEEDS_COMPLETION',
        'FORWARDED_TO_VILLAGE' => 'SURVEYED',
        'VILLAGE_REVIEW' => 'SURVEYED',
        'APPROVED' => 'VERIFIED',
        'FUNDING_ALLOCATED' => 'VERIFIED',
        'PROCUREMENT_IN_PROGRESS' => 'VERIFIED',
        'READY_FOR_HANDOVER' => 'VERIFIED',
        'COMPLETED' => 'VERIFIED',
    ];

    public function up(): void
    {
        $drafts = DB::table('applications')
            ->where('status', 'DRAFT')
            ->whereNull('submitted_at')
            ->whereNull('deleted_at');
        $draftCount = $drafts->count();

        $drafts->update([
            'deleted_at' => now(),
            'status_note' => 'Soft-deleted by legacy status migration',
            'updated_at' => now(),
        ]);

        Log::info('Legacy DRAFT applications soft-deleted during status migration.', [
            'count' => $draftCount,
        ]);

        foreach (self::STATUS_MAP as $oldStatus => $newStatus) {
            $updates = ['status' => $newStatus];
            if ($newStatus === 'VERIFIED') {
                $updates['status_note'] = 'Data dari alur lama';
            }

            DB::table('applications')
                ->where('status', $oldStatus)
                ->update($updates);
        }

        DB::table('verifications')
            ->where('recommendation', 'LAYAK')
            ->update(['recommendation' => 'LAYAK_DITERUSKAN']);

        DB::table('verifications')
            ->where('recommendation', 'DIKEMBALIKAN')
            ->update(['recommendation' => 'PERLU_DILENGKAPI']);
    }

    public function down(): void
    {
        DB::table('applications')
            ->where('status', 'NEEDS_COMPLETION')
            ->update(['status' => 'RETURNED_WITH_NOTES']);

        DB::table('applications')
            ->where('status', 'SURVEYED')
            ->update(['status' => 'FORWARDED_TO_VILLAGE']);

        DB::table('applications')
            ->where('status', 'FORWARDED')
            ->update(['status' => 'APPROVED']);

        DB::table('applications')
            ->where('status', 'VERIFIED')
            ->update(['status' => 'APPROVED']);

        DB::table('applications')
            ->where('status', 'DRAFT')
            ->whereNull('submitted_at')
            ->where('status_note', 'Soft-deleted by legacy status migration')
            ->update([
                'deleted_at' => null,
                'status_note' => null,
            ]);

        DB::table('verifications')
            ->where('recommendation', 'LAYAK_DITERUSKAN')
            ->update(['recommendation' => 'LAYAK']);

        DB::table('verifications')
            ->where('recommendation', 'PERLU_DILENGKAPI')
            ->update(['recommendation' => 'DIKEMBALIKAN']);
    }
};
