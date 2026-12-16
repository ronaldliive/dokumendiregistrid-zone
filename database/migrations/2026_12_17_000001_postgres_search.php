<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') return;
        DB::statement(<<<'SQL'
            ALTER TABLE documents ADD COLUMN search_vector tsvector GENERATED ALWAYS AS (
                setweight(to_tsvector('simple'::regconfig, left(coalesce(title, ''), 16384)), 'A') ||
                setweight(to_tsvector('simple'::regconfig, left(
                    coalesce(responsible, '') || ' ' || coalesce(series, '') || ' ' ||
                    coalesce("to", '') || ' ' || coalesce(function, '') || ' ' ||
                    coalesce(original_id, '') || ' ' || coalesce(reference, ''), 16384)), 'B') ||
                setweight(to_tsvector('simple'::regconfig, left(coalesce(file_contents, ''), 120000)), 'C')
            ) STORED
        SQL);
        DB::statement('CREATE INDEX documents_search_vector_idx ON documents USING gin (search_vector)');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') DB::statement('ALTER TABLE documents DROP COLUMN search_vector');
    }
};
