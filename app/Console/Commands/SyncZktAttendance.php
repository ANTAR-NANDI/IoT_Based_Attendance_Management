<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Support\ZktTransactionLock;

class SyncZktAttendance extends Command
{
    protected $signature = 'attendance:sync-zkt {--from-id= : Import source records with this ID or later}';

    protected $description = 'Copy new ZKT iclock_transaction punches into tblAttendanceLog';

    public function handle(): int
    {
        try {
            return app(ZktTransactionLock::class)->run(fn () => $this->syncPunches());
        } catch (\RuntimeException $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }

    private function syncPunches(): int
    {
        $imported = 0;
        $skipped = 0;
        $backfilledDeviceMappings = 0;
        $unmatchedSerials = [];

        $deviceIdsBySerial = DB::table('tblDevice')
            ->whereNotNull('SerialNo')
            ->pluck('DeviceID', 'SerialNo')
            ->mapWithKeys(fn($id, $serial) => [
                $this->normaliseSerial($serial) => $id,
            ]);

        DB::table('tblAttendanceLog')
            ->select('AttendanceLogID', 'DeviceSerialNo')
            ->whereNull('DeviceID')
            ->whereNotNull('DeviceSerialNo')
            ->orderBy('AttendanceLogID')
            ->chunkById(250, function ($logs) use ($deviceIdsBySerial, &$backfilledDeviceMappings) {
                foreach ($logs as $log) {
                    $deviceId = $deviceIdsBySerial->get(
                        $this->normaliseSerial($log->DeviceSerialNo)
                    );

                    if ($deviceId === null) {
                        continue;
                    }

                    $backfilledDeviceMappings += DB::table('tblAttendanceLog')
                        ->where('AttendanceLogID', $log->AttendanceLogID)
                        ->whereNull('DeviceID')
                        ->update([
                            'DeviceID' => $deviceId,
                            'updated_at' => now(),
                        ]);
                }
            }, 'AttendanceLogID');

        // Uses the default DB_CONNECTION from .env.
        $transactions = DB::table('iclock_transaction')
            ->select('*')
            ->orderBy('id');

        $fromId = $this->option('from-id');

        if ($fromId === null) {
            $fromId = ((int) DB::table('tblAttendanceLog')->max('ZKTTransactionID')) + 1;
        }

        $transactions->where('id', '>=', (int) $fromId);

        $transactions->chunkById(250, function ($rows) use (
            &$imported,
            &$skipped,
            &$unmatchedSerials,
            $deviceIdsBySerial
        ) {
            $payload = [];
            $syncedAt = now();

            $existingLogs = DB::table('tblAttendanceLog')
                ->whereIn('ZKTTransactionID', $rows->pluck('id'))
                ->get([
                    'ZKTTransactionID',
                    'PunchTime',
                    'PunchState',
                    'DeviceSerialNo',
                ])
                ->keyBy('ZKTTransactionID');

            foreach ($rows as $transaction) {
                $existing = $existingLogs->get($transaction->id);

                if ($existing && $this->matchesExistingTransaction($existing, $transaction)) {
                    continue;
                }

                $employeeId = trim((string) $transaction->emp_code);

                if (!ctype_digit($employeeId)) {
                    $skipped++;

                    $this->warn(
                        "Skipped ZKT transaction {$transaction->id}: emp_code '{$employeeId}' is not numeric."
                    );

                    continue;
                }

                $serial = trim((string) ($transaction->terminal_sn ?? ''));
                $deviceId = $serial !== ''
                    ? $deviceIdsBySerial->get($this->normaliseSerial($serial))
                    : null;

                if ($serial !== '' && $deviceId === null) {
                    $unmatchedSerials[$serial] = true;
                }

                $payload[] = [
                    'ZKTTransactionID' => $transaction->id,
                    'EmployeeID' => (int) $employeeId,
                    'DeviceID' => $deviceId,
                    'DeviceSerialNo' => $serial ?: null,
                    'PunchTime' => $transaction->punch_time,
                    'PunchState' => is_numeric($transaction->punch_state)
                        ? (int) $transaction->punch_state
                        : null,
                    'VerifyMode' => $transaction->verify_type,
                    'WorkCode' => $transaction->work_code,
                    'Temperature' => $transaction->temperature,
                    'Mask' => in_array((int) $transaction->is_mask, [0, 1], true)
                        ? (int) $transaction->is_mask
                        : null,
                    'UploadSource' => 'ZKTeco',
                    'SyncTime' => $syncedAt,
                    'IsProcessed' => false,
                    'created_at' => $syncedAt,
                    'updated_at' => $syncedAt,
                ];
            }

            if ($payload) {
                DB::table('tblAttendanceLog')->upsert(
                    $payload,
                    ['ZKTTransactionID'],
                    [
                        'EmployeeID',
                        'DeviceID',
                        'DeviceSerialNo',
                        'PunchTime',
                        'PunchState',
                        'VerifyMode',
                        'WorkCode',
                        'Temperature',
                        'Mask',
                        'UploadSource',
                        'SyncTime',
                        'IsProcessed',
                        'updated_at',
                    ]
                );

                $imported += count($payload);
            }
        }, 'id');

        $this->info(
            "ZKT sync complete: {$imported} imported, {$skipped} skipped, {$backfilledDeviceMappings} device mappings repaired."
        );

        foreach (array_keys($unmatchedSerials) as $serial) {
            $this->warn(
                "No tblDevice matches ZKT terminal serial {$serial}; its punches were imported with DeviceID NULL."
            );
        }

        return self::SUCCESS;
    }

    private function normaliseSerial(mixed $serial): string
    {
        return strtoupper(trim((string) $serial));
    }

    private function matchesExistingTransaction(object $attendance, object $transaction): bool
    {
        return (string) $attendance->PunchTime === (string) $transaction->punch_time
            && (int) ($attendance->PunchState ?? -1) === (int) ($transaction->punch_state ?? -1)
            && $this->normaliseSerial($attendance->DeviceSerialNo)
            === $this->normaliseSerial($transaction->terminal_sn ?? null);
    }
}
