<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('zkt_sync_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('source_fingerprint', 64);
            $table->unsignedBigInteger('last_processed_id')->default(0);
            $table->timestamps();
        });
        Schema::create('zkt_history_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('roster_person_id')->primary();
            $table->string('zkt_user_id', 50);
            $table->string('request_token', 36);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('zkt_history_requests'); Schema::dropIfExists('zkt_sync_state'); }
};
