<?php

namespace App\Lib\Import;

use App\Models\Organisation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\DomCrawler\Crawler;

class ImportHealth
{
    private function row(string $url)
    {
        DB::table('registry_import_health')->insertOrIgnore([
            'registry_url' => $url, 'monitoring_since' => now(),
        ]);
        return DB::table('registry_import_health')->where('registry_url', $url);
    }

    public function recordSuccess(Organisation $org, $started): void
    {
        $row = $this->row($org->registry_base_uri);
        $new = DB::table('documents')->where('organisation_id', $org->id)->where('created_at', '>=', $started)->max('created_at');
        $row->update(['last_success_at' => now(), 'consecutive_failures' => 0] + ($new ? ['last_new_document_at' => $new] : []));
    }

    public function recordFailure(Organisation $org): void
    {
        $this->row($org->registry_base_uri)->increment('consecutive_failures');
    }

    public function registries(): array
    {
        $registries = [];
        foreach (file(resource_path('registries.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $url) {
            if (filter_var(trim($url), FILTER_VALIDATE_URL)) {
                $registries[trim($url)] = ['name' => trim($url), 'type' => 'delta-adr'];
            }
        }
        foreach (Organisation::all() as $org) {
            $registries[$org->registry_base_uri] = ['name' => $org->name, 'type' => $org->fetcher_type, 'org' => $org];
        }
        return $registries;
    }

    public function probe(string $url, string $type): ?string
    {
        $endpoint = match ($type) {
            'delta-adr' => rtrim($url, '/') . '/otsing',
            'riigikogu' => 'https://www.riigikogu.ee/wp-json/riigikogu/v1/ems/documents?page=0&size=1',
            default => $url,
        };

        try {
            $request = Http::timeout(8)->connectTimeout(3)->withOptions(['allow_redirects' => false]);
            if ($url !== $endpoint) {
                $root = $request->get($url);
                if (in_array($root->status(), [403, 404, 410], true)) {
                    return 'HTTP ' . $root->status() . ' registri juurlehel';
                }
            }
            $response = $request->get($endpoint);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            return 'Ühendus- või TLS-viga';
        }
        if (!$response->successful()) {
            return 'HTTP ' . $response->status();
        }
        $html = $response->body();
        $valid = match ($type) {
            'delta-adr' => (new Crawler($html))->filter('input[name="regDateBegin"], input[name="_documentTypes"], input[name="documentTypes"]')->count() > 0,
            'riigikogu' => is_array($response->json('page')) && isset($response->json('page')['totalPages']),
            'rmk' => (bool) preg_match('/<html\b/i', $html) && (bool) preg_match('/\b(?:RMK|dokumendiregister)\b/i', $html),
            'riigikantselei-dhs' => (bool) preg_match('/(?:avalikteave\.nsf|avalik\s+teave|dokumendiregister)/iu', $html),
            'tallinn-atp' => (bool) preg_match('/(?:dokumendiregister|dokumendiotsing|command=search)/iu', $html),
            default => false,
        };
        return $valid ? null : 'Registri lehte ei saanud parsida';
    }

    public function scan(): array
    {
        $results = [];
        foreach ($this->registries() as $url => $registry) {
            $query = $this->row($url);
            $entry = $query->first();
            $updates = ['endpoint_problem' => $this->probe($url, $registry['type'])];
            if (isset($registry['org'])) {
                $org = $registry['org'];
                if (!$entry->last_success_at && $org->last_fetched_at) {
                    $updates['last_success_at'] = $org->last_fetched_at;
                }
                if (!$entry->last_new_document_at) {
                    $updates['last_new_document_at'] = DB::table('documents')->where('organisation_id', $org->id)->max('created_at');
                }
            }
            $query->update($updates);
            $results[$url] = $this->problems((object) array_replace((array) $entry, $updates));
        }
        ksort($results);
        return array_filter($results);
    }

    public function problems(object $row): array
    {
        $override = config('import_health.overrides', [])[$row->registry_url] ?? [];
        $days = max(1, (int) ($override['stale_days'] ?? config('import_health.stale_days', 7)));
        $n = max(1, (int) ($override['consecutive_failures'] ?? config('import_health.consecutive_failures', 3)));
        $since = Carbon::parse($row->last_new_document_at ?? $row->monitoring_since);
        $problems = [];
        if ($since->lte(now()->subDays($days))) {
            $problems[] = "Uusi dokumente pole tulnud vähemalt $days päeva";
        }
        if ($row->endpoint_problem) {
            $problems[] = $row->endpoint_problem;
        }
        if ($row->consecutive_failures >= $n) {
            $problems[] = "Import tõrkus vähemalt $n korda järjest";
        }
        return $problems;
    }
}
