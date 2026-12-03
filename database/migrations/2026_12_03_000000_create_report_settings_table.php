<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('report_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->string('organization_name', 200)->nullable();
            $table->text('address')->nullable();
            $table->text('footer_text')->nullable();
            $table->string('logo_mime', 30)->nullable();
            $table->longText('logo_base64')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void { Schema::dropIfExists('report_settings'); }
};
