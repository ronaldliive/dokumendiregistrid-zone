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
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $organisation = $table->foreignIdFor(\App\Models\Organisation::class);
            if (\Illuminate\Support\Facades\DB::getDriverName() !== 'pgsql') $organisation->constrained();

            $table->longText('ai_title')->nullable();
            $table->longText('ai_summary')->nullable();

            $table->text('url')->nullable();
            $table->string('original_id');

            $table->text('title');
            $table->text('reference');
            $table->date('registration_date');
            $table->text('type');

            $table->text('function')->nullable();
            $table->text('series')->nullable();
            $table->text('dossier')->nullable();

            $table->string('restriction');

            $table->text('to')->nullable();
            $table->text('method')->nullable();
            $table->text('responsible')->nullable();

            $table->timestamps();

            $table->longText('file_contents')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
