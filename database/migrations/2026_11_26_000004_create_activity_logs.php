<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('user_name', 255)->nullable();
            $table->string('module', 80)->index();
            $table->string('action', 50)->index();
            $table->string('status', 20);
            $table->string('description', 255);
            $table->string('record_id', 100)->nullable();
            $table->longText('before_data')->nullable();
            $table->longText('after_data')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->index();
        });
        DB::table('access_audit_log')->orderBy('id')->chunk(500, function ($entries) {
            $rows = $entries->map(fn ($entry) => [
                'user_id' => $entry->actor_id, 'user_name' => $entry->actor_name,
                'module' => 'Permissions', 'action' => 'Permission Change', 'status' => 'Successful',
                'description' => $entry->action.' · '.$entry->target_type, 'record_id' => (string) $entry->target_id,
                'before_data' => $entry->before_data, 'after_data' => $entry->after_data,
                'ip_address' => null, 'created_at' => $entry->created_at,
            ])->all();
            if ($rows) DB::table('activity_logs')->insert($rows);
        });
        $role = DB::table('access_roles')->where('is_system', true)->first();
        if ($role) {
            $permissions = json_decode($role->permissions, true) ?: [];
            DB::table('access_roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values(array_unique([...$permissions, 'audit.view', 'audit.export']))), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
