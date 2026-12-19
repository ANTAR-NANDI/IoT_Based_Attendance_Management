# Separate ZKT and Laravel databases

Keep BioTime device tables, including `iclock_transaction`, in the ZKT database. The default Laravel connection is the destination; the `zkt_source` connection is read-only and is used only for reading source punches.

## Prepare

1. Pause the scheduler and sync during cutover. Do not delete or alter ZKT tables. Take and verify a restorable backup appropriate to the available storage. Exporting reports to PDF or Excel is not a database backup.
2. Restore the Laravel schema **and data** into the new Laravel database, including `users`, access roles, permissions, audit logs, settings, roster and device mappings, and `migrations`. Preserve primary keys, foreign keys and the existing `APP_KEY`. A fresh migration alone creates empty tables. Inspect dependencies and restore into a staging database first.
3. On the Laravel destination, inspect `php artisan migrate:status` and apply the new `2026_12_19_000000_create_zkt_sync_state_tables.php` migration only after confirming the correct database. Do not use `migrate:fresh`, `db:wipe`, or import the Laravel migrations into the ZKT database.
4. Configure the default `DB_*` values for the Laravel database. Set `ZKT_DB_CONNECTION=zkt_source`, `ZKT_DB_HOST`, `ZKT_DB_PORT`, `ZKT_DB_DATABASE`, `ZKT_DB_USERNAME`, and `ZKT_DB_PASSWORD` for the source. Use a source account with only SELECT on `iclock_transaction`. Preserve the existing `APP_KEY`, and clear the Laravel config cache after configuration. Protect credentials and do not commit `.env`.
5. Source `iclock_transaction.id` and target `tblAttendanceLog.ZKTTransactionID` must each have a unique index. The command checks these; it never changes the source schema. Check terminal serial mappings in Laravel `tblDevice`, and match each person's numeric ZKT ID.

## Sync and verify

Run `php artisan attendance:sync-zkt --from-id=1` for a full historical reconciliation once the configured target is confirmed. If the destination already has punches, verify they came from the *same* ZKT source before using this command. Conflicting employee/time/terminal records stop the sync; earlier chunks may already have been committed. Review output for skipped invalid IDs and unmatched terminal serials. Compare counts and representative employees, dates, and room reports; source duplicate punches and invalid IDs may prevent identical counts. Repeating a reconciliation must not create duplicate target source IDs.

Before enabling the updated sync on MySQL, apply `2026_12_19_000001_add_microseconds_to_attendance_punch_time.php` to the Laravel database. It changes `PunchTime` to DATETIME(6), preserving fractional seconds; it cannot recover fractions already lost in old target records. It can lock the table while altering it. Reconcile one source row with `php artisan attendance:sync-zkt --only-id=1079059`; this does not advance the normal cursor. The command reads the source's current value, including any manually edited date. Exact same employee/time/terminal duplicates still require review.

Normal `php artisan attendance:sync-zkt` uses a persisted source cursor. The first run initializes the cursor from the destination's maximum source ID, so run a historical reconciliation to recover gaps when restoring existing attendance data. A changed source identity or backwards source maximum stops the command for review. Source IDs must remain stable and be committed in order; backdated inserts or transactions committed below the cursor require periodic explicit reconciliation. Manual `--from-id` runs do not advance the normal cursor.

The existing Laravel scheduler requests a sync each minute; configure the server's scheduler separately. When a faculty record is created, or its ZKT ID changes, a pending history request replays that person's source punches on a later sync. Up to 100 pending people are handled per run. Requests persist if the source is unavailable. Employee deletion deletes local attendance but leaves ZKT source punches intact. The same biometric ID must not be reused for a different person.

History replay scans the source for matching IDs and may become expensive on a large source; monitor duration. Confirm backups and all reports before removing any old Laravel tables. No table is deleted by these instructions.
