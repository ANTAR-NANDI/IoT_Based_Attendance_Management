<?php

use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('access_roles', function (Blueprint $table) {
            $table->id(); $table->string('name', 100)->unique(); $table->text('permissions'); $table->boolean('is_system')->default(false); $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('access_role_id')->nullable()->constrained('access_roles')->restrictOnDelete();
            $table->text('permission_overrides')->nullable();
        });
        Schema::create('access_audit_log', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('actor_id')->nullable(); $table->string('actor_name'); $table->string('action', 80); $table->string('target_type', 30); $table->unsignedBigInteger('target_id'); $table->text('before_data')->nullable(); $table->text('after_data')->nullable(); $table->timestamp('created_at')->useCurrent();
        });
        $adminId = DB::table('access_roles')->insertGetId(['name' => 'Admin', 'permissions' => json_encode(PermissionCatalog::keys()), 'is_system' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('role', 'admin')->update(['access_role_id' => $adminId]);
    }

    public function down(): void
    {
        Schema::dropIfExists('access_audit_log');
        Schema::table('users', function (Blueprint $table) { $table->dropConstrainedForeignId('access_role_id'); $table->dropColumn('permission_overrides'); });
        Schema::dropIfExists('access_roles');
    }
};
