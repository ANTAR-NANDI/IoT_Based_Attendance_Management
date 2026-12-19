<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Support\ZktTransactionLock;

class SyncZktAttendance extends Command
{
    protected $signature = 'attendance:sync-zkt {--from-id= : Import source records with this ID or later} {--only-id= : Reconcile exactly one source transaction}';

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
        $source = config('database.zkt_source_connection') ?: config('database.default');
        $separate = (bool) config('database.zkt_source_connection');
        $sourceDb = DB::connection($source);
        if (!$sourceDb->getSchemaBuilder()->hasTable('iclock_transaction')) throw new \RuntimeException('The configured ZKT source does not contain iclock_transaction.');
        $lastProcessed = null;
        if ($separate) {
            if (!Schema::hasTable('zkt_sync_state') || !Schema::hasTable('zkt_history_requests')) throw new \RuntimeException('Run the ZKT sync migration in the Laravel database before syncing.');
            $sourceIndexes = $sourceDb->getSchemaBuilder()->getIndexes('iclock_transaction');
            if (!collect($sourceIndexes)->contains(fn ($i) => ($i['unique'] || $i['primary']) && array_map('strtolower', $i['columns']) === ['id'])) throw new \RuntimeException('The ZKT transaction id needs a unique index before syncing. The source was not modified.');
            if (!Schema::hasTable('tblAttendanceLog') || !Schema::hasColumn('tblAttendanceLog', 'ZKTTransactionID') || !collect(Schema::getIndexes('tblAttendanceLog'))->contains(fn ($i) => $i['unique'] && array_map('strtolower', $i['columns']) === ['zkttransactionid'])) throw new \RuntimeException('The Laravel attendance table needs a unique ZKTTransactionID index before syncing.');
            if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                $column = DB::selectOne('SELECT DATETIME_PRECISION AS precision_value FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', ['tblAttendanceLog', 'PunchTime']);
                if (!$column || (int) $column->precision_value < 6) throw new \RuntimeException('The Laravel PunchTime column needs microsecond precision. Run the attendance precision migration after verifying the destination database.');
            }
            $settings = config('database.connections.'.$source);
            $fingerprint = hash('sha256', json_encode([$settings['driver'] ?? '', $settings['host'] ?? '', $settings['port'] ?? '', $settings['database'] ?? '']));
            $state = DB::table('zkt_sync_state')->where('id', 1)->first();
            if (!$state) {
                $initial = (int) DB::table('tblAttendanceLog')->max('ZKTTransactionID');
                DB::table('zkt_sync_state')->insert(['id' => 1, 'source_fingerprint' => $fingerprint, 'last_processed_id' => $initial, 'created_at' => now(), 'updated_at' => now()]);
                $lastProcessed = $initial;
            } else {
                if (!hash_equals($state->source_fingerprint, $fingerprint)) throw new \RuntimeException('The ZKT source differs from the saved sync state. Review it before continuing.');
                $lastProcessed = (int) $state->last_processed_id;
            }
            if ($lastProcessed > (int) $sourceDb->table('iclock_transaction')->max('id')) throw new \RuntimeException('The source transaction ID has moved backwards. Review the ZKT database before syncing.');
        }
        $imported = 0;
        $skipped = 0;
        $backfilledDeviceMappings = 0;
        $unmatchedSerials = [];

        $deviceIdsBySerial = collect();
        foreach (DB::table('tblDevice')->whereNotNull('SerialNo')->get(['DeviceID', 'SerialNo']) as $device) {
            $serial = $this->normaliseSerial($device->SerialNo);
            if ($serial === '') continue;
            if ($deviceIdsBySerial->has($serial)) throw new \RuntimeException('Multiple devices have the same serial number. Resolve the duplicate before syncing.');
            $deviceIdsBySerial->put($serial, $device->DeviceID);
        }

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

        $transactions = $sourceDb->table('iclock_transaction')
            ->select('*')
            ->orderBy('id');

        $fromId = $this->option('from-id');
        $onlyId = $this->option('only-id');
        if ($fromId !== null && $onlyId !== null) throw new \RuntimeException('Use either --from-id or --only-id, not both.');
        if ($onlyId !== null && (!ctype_digit((string) $onlyId) || (int) $onlyId < 1)) throw new \RuntimeException('--only-id must be a positive integer.');

        if ($fromId !== null && (!ctype_digit((string) $fromId) || (int) $fromId < 1)) {
            throw new \RuntimeException('--from-id must be a positive integer.');
        }

        if ($fromId === null) {
            $fromId = ($lastProcessed ?? (int) DB::table('tblAttendanceLog')->max('ZKTTransactionID')) + 1;
        }

        if ($onlyId !== null) $transactions->where('id', (int) $onlyId);
        else $transactions->where('id', '>=', (int) $fromId);

        $consume = function ($rows) use (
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
                    'EmployeeID',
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

                $normalizedEmployeeId = ltrim($employeeId, '0');
                if (!ctype_digit($employeeId) || $normalizedEmployeeId === '' || strlen($normalizedEmployeeId) > 18) {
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
                // MySQL upsert also reacts to the employee/time/device unique
                // index. Refuse collisions rather than overwrite another ID.
                $naturalKeys = [];
                foreach ($payload as $entry) {
                    if ($entry['DeviceSerialNo'] === null) continue;
                    $key = json_encode([$entry['EmployeeID'], $entry['PunchTime'], strtolower($entry['DeviceSerialNo'])]);
                    if (isset($naturalKeys[$key])) throw new \RuntimeException('Multiple source punches share an employee, time and terminal. Review the source duplicates before continuing.');
                    $naturalKeys[$key] = true;
                    $collision = DB::table('tblAttendanceLog')->where('EmployeeID', $entry['EmployeeID'])->where('PunchTime', $entry['PunchTime'])->where('DeviceSerialNo', $entry['DeviceSerialNo'])->where(function ($q) use ($entry) { $q->whereNull('ZKTTransactionID')->orWhere('ZKTTransactionID', '!=', $entry['ZKTTransactionID']); })->exists();
                    if ($collision) throw new \RuntimeException('A different attendance record has the same employee, time and terminal as source transaction '.$entry['ZKTTransactionID'].'. Review before continuing.');
                }
                DB::transaction(function () use ($payload, $existingLogs) {
                    foreach ($payload as $entry) {
                        if ($existingLogs->has($entry['ZKTTransactionID'])) {
                            $id = $entry['ZKTTransactionID'];
                            unset($entry['ZKTTransactionID'], $entry['created_at']);
                            DB::table('tblAttendanceLog')->where('ZKTTransactionID', $id)->update($entry);
                        } else {
                            DB::table('tblAttendanceLog')->insert($entry);
                        }
                    }
                });

                $imported += count($payload);
            }
        };
        $manual = $this->option('from-id') !== null || $onlyId !== null;
        if ($onlyId !== null && !(clone $transactions)->exists()) throw new \RuntimeException('The requested ZKT transaction was not found.');
        $transactions->chunkById(250, function ($rows) use ($consume, $separate, $manual) {
            $consume($rows);
            if ($separate && !$manual) DB::table('zkt_sync_state')->where('id', 1)->update(['last_processed_id' => $rows->last()->id, 'updated_at' => now()]);
        }, 'id');

        if ($separate && $onlyId === null) {
            $pending = DB::table('zkt_history_requests')->orderBy('updated_at')->limit(100)->get();
            foreach ($pending as $request) {
                $person = DB::table('tblRosterPerson')->where('RosterPersonID', $request->roster_person_id)->first(['ZKUserID']);
                if ($person && \App\Support\DailyPunches::biometricKey($person->ZKUserID) === $request->zkt_user_id) {
                    $driver = $sourceDb->getDriverName();
                    $normalized = $driver === 'sqlite' ? "COALESCE(NULLIF(LTRIM(TRIM(emp_code), '0'), ''), '0')" : "COALESCE(NULLIF(TRIM(LEADING '0' FROM TRIM(emp_code)), ''), '0')";
                    $sourceDb->table('iclock_transaction')->whereRaw($normalized.' = ?', [$request->zkt_user_id])->orderBy('id')->chunkById(250, $consume, 'id');
                }
                DB::table('zkt_history_requests')->where('roster_person_id', $request->roster_person_id)->where('request_token', $request->request_token)->delete();
            }
        }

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
            && (string) $attendance->EmployeeID === (string) ((int) $transaction->emp_code)
            && (int) ($attendance->PunchState ?? -1) === (int) ($transaction->punch_state ?? -1)
            && $this->normaliseSerial($attendance->DeviceSerialNo)
            === $this->normaliseSerial($transaction->terminal_sn ?? null);
    }
}
