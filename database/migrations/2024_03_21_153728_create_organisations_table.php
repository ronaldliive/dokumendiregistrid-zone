<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->string('registry_base_uri')->unique();
            $table->timestamp('last_fetched_at')->nullable();
            $table->timestamp('earliest_fetched_at')->nullable();
            $table->timestamps();
        });
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') {
            Schema::table('documents', function (Blueprint $table) {
                $table->foreign('organisation_id')->references('id')->on('organisations');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') {
            Schema::table('documents', fn (Blueprint $table) => $table->dropForeign(['organisation_id']));
        }
        Schema::dropIfExists('organisations');
    }
};
