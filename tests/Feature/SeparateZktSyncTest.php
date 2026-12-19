<?php

namespace Tests\Feature;

use App\Support\ZktHistoryRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SeparateZktSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.zkt_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''], 'database.zkt_source_connection' => 'zkt_test']);
        DB::purge('sqlite'); DB::purge('zkt_test');
        foreach (['CREATE TABLE tblDevice (DeviceID INTEGER PRIMARY KEY, SerialNo TEXT)', 'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, ZKUserID TEXT)', 'CREATE TABLE zkt_history_requests (roster_person_id INTEGER PRIMARY KEY,zkt_user_id TEXT,request_token TEXT,created_at TEXT,updated_at TEXT)', 'CREATE TABLE zkt_sync_state (id INTEGER PRIMARY KEY,source_fingerprint TEXT,last_processed_id INTEGER,created_at TEXT,updated_at TEXT)', 'CREATE TABLE tblAttendanceLog (AttendanceLogID INTEGER PRIMARY KEY AUTOINCREMENT,ZKTTransactionID INTEGER UNIQUE,EmployeeID INTEGER,DeviceID INTEGER,DeviceSerialNo TEXT,PunchTime TEXT,PunchState INTEGER,VerifyMode INTEGER,WorkCode TEXT,Temperature NUMERIC,Mask INTEGER,UploadSource TEXT,SyncTime TEXT,IsProcessed INTEGER,created_at TEXT,updated_at TEXT)'] as $sql) DB::statement($sql);
        $source = DB::connection('zkt_test');
        $source->statement('CREATE TABLE iclock_transaction (id INTEGER PRIMARY KEY,emp_code TEXT,punch_time TEXT,punch_state INTEGER,terminal_sn TEXT,verify_type INTEGER,work_code TEXT,temperature NUMERIC,is_mask INTEGER)');
        $source->table('iclock_transaction')->insert(['id' => 1, 'emp_code' => '00123', 'punch_time' => '2026-12-01 09:00:00', 'punch_state' => 0, 'terminal_sn' => 'ABC', 'verify_type' => 1, 'work_code' => '', 'temperature' => null, 'is_mask' => 0]);
        $source->statement('PRAGMA query_only = ON');
    }

    public function test_sync_uses_read_only_source_and_restores_history_after_readding_person(): void
    {
        $this->assertSame(0, Artisan::call('attendance:sync-zkt'));
        $this->assertSame(1, DB::table('tblAttendanceLog')->count());
        DB::table('tblAttendanceLog')->delete();
        $this->assertSame(0, Artisan::call('attendance:sync-zkt'));
        $this->assertSame(0, DB::table('tblAttendanceLog')->count());
        DB::table('tblRosterPerson')->insert(['RosterPersonID' => 3, 'ZKUserID' => '123']);
        ZktHistoryRequest::enqueue(3, '123');
        $this->assertSame(0, Artisan::call('attendance:sync-zkt'));
        $this->assertSame(1, DB::table('tblAttendanceLog')->count());
        $this->assertSame(0, DB::table('zkt_history_requests')->count());
        $this->assertSame(0, Artisan::call('attendance:sync-zkt'));
        $this->assertSame(1, DB::table('tblAttendanceLog')->count());
        $this->assertSame(1, DB::connection('zkt_test')->table('iclock_transaction')->count());
    }
}
