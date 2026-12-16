<?php

namespace App\Lib\DB;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SearchDialect
{
    public static function query(?string $search): Builder
    {
        if ($search === null || $search === '') return DB::table('documents');
        return DB::getDriverName() === 'pgsql'
            ? DB::table('documents')->whereRaw("search_vector @@ websearch_to_tsquery('simple', ?)", [$search])
            : DB::table('fts_documents')->join('documents', 'fts_documents.rowid', '=', 'documents.id')
                ->whereFullText('fts_documents', $search);
    }

    public static function rank(Builder $query, ?string $search): Builder
    {
        if ($search === null || $search === '') return $query->orderByDesc('documents.id');
        if (DB::getDriverName() === 'pgsql') {
            return $query->orderByRaw("ts_rank_cd(search_vector, websearch_to_tsquery('simple', ?)) DESC", [$search])
                ->orderByDesc('documents.id');
        }
        return $query->orderBy('rank')->orderByDesc('documents.id');
    }

    public static function datePart(string $part): string
    {
        $year = $part === 'year';
        return DB::getDriverName() === 'pgsql'
            ? ($year ? "to_char(registration_date, 'YYYY')" : "to_char(registration_date, 'MM')")
            : ($year ? "strftime('%Y', registration_date)" : "strftime('%m', registration_date)");
    }

    public static function fillFileContents(?int $id = null): void
    {
        $aggregate = DB::getDriverName() === 'pgsql' ? 'string_agg' : 'group_concat';
        DB::update("update documents set file_contents = (select $aggregate(f.name || ' ' || f.contents, '  ') from files f where f.document_id = documents.id)"
            . ($id === null ? '' : ' where id = ?'), $id === null ? [] : [$id]);
    }
}
