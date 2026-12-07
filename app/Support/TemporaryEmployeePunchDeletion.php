<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TemporaryEmployeePunchDeletion
{
    /** The temporary behavior remains enabled until the deployment is manually reverted. */
    public static function enabled(): bool
    {
        return true;
    }

    /** Must run in the same transaction as employee deletion. */
    public function deleteFor(object $person, bool $confirmed): array
    {
        $this->requireTransactionalTables();
        $rawId = trim((string) ($person->ZKUserID ?? ''));
        if ($rawId === '') return ['attendance_punches_deleted' => 0, 'zkt_punches_deleted' => 0];
        $key = DailyPunches::biometricKey($rawId);
        if ($key === null || strlen($key) > 18) throw new \RuntimeException('The ZKT user ID is not a supported numeric ID. Review this employee manually before deletion.');
        foreach (DB::table('tblRosterPerson')->whereNotNull('ZKUserID')->get(['RosterPersonID', 'ZKUserID']) as $other) {
            if ((int) $other->RosterPersonID !== (int) $person->RosterPersonID && DailyPunches::biometricKey($other->ZKUserID) === $key) {
                throw new \RuntimeException('This ZKT ID is shared by another person. Resolve the duplicate before deleting any attendance.');
            }
        }
        $sourceIds = [];
        if (Schema::hasTable('iclock_transaction')) {
            if (!Schema::hasColumn('iclock_transaction', 'emp_code') || !Schema::hasColumn('iclock_transaction', 'id')) {
                throw new \RuntimeException('The ZKT transaction table is missing the id or emp_code column. No records were deleted.');
            }
            $driver = DB::connection()->getDriverName();
            $normalization = $driver === 'sqlite' ? "COALESCE(NULLIF(LTRIM(TRIM(emp_code), '0'), ''), '0') = ?" : "COALESCE(NULLIF(TRIM(LEADING '0' FROM TRIM(emp_code)), ''), '0') = ?";
            $sourceIds = DB::table('iclock_transaction')->whereRaw($normalization, [$key])->lockForUpdate()->pluck('id')->all();
        }
        $attendanceCount = DB::table('tblAttendanceLog')->where('EmployeeID', $key)->count();
        if (($sourceIds || $attendanceCount) && !$confirmed) throw new \RuntimeException('Confirm permanent deletion of the employee and both sets of biometric punches before continuing.');
        if ($sourceIds) $this->requireUnreferenced($sourceIds);
        $deletedAttendance = DB::table('tblAttendanceLog')->where('EmployeeID', $key)->delete();
        $deletedSource = 0;
        foreach (array_chunk($sourceIds, 500) as $ids) $deletedSource += DB::table('iclock_transaction')->whereIn('id', $ids)->delete();
        return ['attendance_punches_deleted' => $deletedAttendance, 'zkt_punches_deleted' => $deletedSource];
    }

    private function requireTransactionalTables(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') return;
        if ($driver !== 'mysql' && $driver !== 'mariadb') throw new \RuntimeException('Temporary punch deletion is not supported for this database.');
        $tables = ['iclock_transaction', 'tblAttendanceLog', 'tblRosterPerson', 'tblRosterAssignment', 'tblCampusAttendanceApproval', 'tblTeacherAttendanceCorrection', 'tblTeacher', 'tblRoutine', 'users'];
        $tables = array_values(array_filter($tables, fn ($table) => Schema::hasTable($table)));
        $required = ['tblattendancelog', 'tblrosterperson', 'tblrosterassignment', 'users'];
        if (array_diff($required, array_map('strtolower', $tables))) throw new \RuntimeException('A required database table is missing. No records were deleted.');
        $placeholders = implode(',', array_fill(0, count($tables), '?'));
        $rows = DB::select('SELECT TABLE_NAME AS table_name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) IN ('.$placeholders.')', array_map('strtolower', $tables));
        if (count($rows) !== count($tables)) throw new \RuntimeException('A required database table is missing. No records were deleted.');
        foreach ($rows as $row) if (strtolower((string) $row->engine) !== 'innodb') throw new \RuntimeException('All affected tables must use InnoDB to delete safely. No records were deleted.');
    }

    private function requireUnreferenced(array $sourceIds): void
    {
        // Some BioTime installations have this relationship without an enforced foreign key.
        if (Schema::hasTable('att_payloadeffectpunch') && Schema::hasColumn('att_payloadeffectpunch', 'trans_id')) {
            foreach (array_chunk($sourceIds, 500) as $ids) {
                if (DB::table('att_payloadeffectpunch')->whereIn('trans_id', $ids)->exists()) throw new \RuntimeException('A ZKT punch is linked to a payroll record. Review the related record before deleting this employee.');
            }
        }
        if (DB::connection()->getDriverName() === 'sqlite') {
            $references = [];
            foreach (Schema::getTables() as $table) {
                foreach (Schema::getForeignKeys($table['name']) as $fk) {
                    if (strtolower($fk['foreign_table']) !== 'iclock_transaction') continue;
                    foreach ($fk['columns'] as $index => $column) $references[] = (object) ['table_name' => $table['name'], 'column_name' => $column, 'referenced_column' => $fk['foreign_columns'][$index] ?? null];
                }
            }
        } else {
            $references = DB::select('SELECT TABLE_SCHEMA AS table_schema, TABLE_NAME AS table_name, COLUMN_NAME AS column_name, REFERENCED_COLUMN_NAME AS referenced_column FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND LOWER(REFERENCED_TABLE_NAME) = ? AND REFERENCED_COLUMN_NAME IS NOT NULL', ['iclock_transaction']);
        }
        foreach ($references as $reference) {
            if (strtolower((string) $reference->referenced_column) !== 'id') throw new \RuntimeException('A ZKT table relationship requires manual review. No records were deleted.');
            foreach (array_chunk($sourceIds, 500) as $ids) {
                $table = isset($reference->table_schema) ? $reference->table_schema.'.'.$reference->table_name : $reference->table_name;
                if (DB::table($table)->whereIn($reference->column_name, $ids)->exists()) throw new \RuntimeException('A ZKT punch is linked to another record. Review the related record before deleting this employee.');
            }
        }
    }

    /** Block database cascades that would remove or alter another record. */
    public function assertNoForeignReferences(string $parent, string $parentColumn, array $ids, ?int $ownRosterPersonId = null): void
    {
        if (!$ids) return;
        if (DB::connection()->getDriverName() === 'sqlite') {
            $references = [];
            foreach (Schema::getTables() as $table) foreach (Schema::getForeignKeys($table['name']) as $fk) {
                if (strtolower($fk['foreign_table']) !== strtolower($parent)) continue;
                foreach ($fk['columns'] as $index => $column) $references[] = (object) ['table_name' => $table['name'], 'column_name' => $column, 'referenced_column' => $fk['foreign_columns'][$index] ?? null];
            }
        } else {
            $references = DB::select('SELECT TABLE_SCHEMA AS table_schema, TABLE_NAME AS table_name, COLUMN_NAME AS column_name, REFERENCED_COLUMN_NAME AS referenced_column FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA = DATABASE() AND LOWER(REFERENCED_TABLE_NAME) = ? AND REFERENCED_COLUMN_NAME IS NOT NULL', [strtolower($parent)]);
        }
        foreach ($references as $ref) {
            if (strtolower((string) $ref->referenced_column) !== strtolower($parentColumn)) throw new \RuntimeException('A related database relationship needs review. No records were deleted.');
            foreach (array_chunk($ids, 500) as $chunk) {
                $table = isset($ref->table_schema) ? $ref->table_schema.'.'.$ref->table_name : $ref->table_name;
                $query = DB::table($table)->whereIn($ref->column_name, $chunk);
                $sameDatabase = !isset($ref->table_schema) || strtolower($ref->table_schema) === strtolower(DB::connection()->getDatabaseName());
                if ($ownRosterPersonId !== null && $sameDatabase && strtolower($parent) === 'tblrosterassignment' && strtolower($ref->table_name) === 'tblrosterassignment') $query->where('RosterPersonID', '!=', $ownRosterPersonId);
                if ($query->exists()) throw new \RuntimeException('A shared or related record prevents safe deletion. No records were deleted.');
            }
        }
    }
}
