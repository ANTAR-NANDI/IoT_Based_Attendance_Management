<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class ZktTransactionLock
{
    private const NAME = 'attendance_zkt_punch_sync_delete';

    public function run(callable $callback): mixed
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') return $callback();
        if (!in_array($driver, ['mysql', 'mariadb'], true)) throw new \RuntimeException('ZKT punch operations are not supported on this database.');
        $connection = DB::connection();
        $lock = $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [self::NAME]);
        if ((int) ($lock->acquired ?? 0) !== 1) throw new \RuntimeException('A ZKT sync or deletion is running. Please try again shortly.');
        try { return $callback(); }
        finally {
            try { $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [self::NAME]); }
            catch (\Throwable $exception) { report($exception); }
        }
    }
}
