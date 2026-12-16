<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('registry_import_health', function (Blueprint $table) {
            $table->string('registry_url')->primary();
            $table->timestamp('monitoring_since');
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_new_document_at')->nullable();
            $table->unsignedInteger('consecutive_failures')->default(0);
            $table->string('endpoint_problem')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registry_import_health');
    }
};
