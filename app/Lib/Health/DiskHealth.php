<?php

namespace App\Lib\Health;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class DiskHealth
{
    /** Configured directories are explicit: missing paths are not treated as healthy. */
    public function paths(): array
    {
        return array_filter(config('disk-health.paths', []), static fn ($path) => is_string($path) && $path !== '');
    }

    public function measure(string $path): ?array
    {
        if (is_file($path)) {
            $path = dirname($path);
        }
        if (!is_dir($path)) {
            return null;
        }
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);
        if ($total === false || $free === false || $total <= 0) {
            return null;
        }
        return ['total' => (int) $total, 'free' => (int) $free, 'percent' => 100 * (1 - $free / $total)];
    }

    public function databaseBytes(): ?int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return null;
        }

        return (int) DB::selectOne('SELECT pg_database_size(current_database()) AS bytes')->bytes;
    }

    public function assess(?int $currentBytes, ?int $previousBytes): array
    {
        $issues = [];
        $mounts = [];
        $critical = (int) config('disk-health.critical_percent');
        $warning = (int) config('disk-health.warning_percent');
        foreach ($this->paths() as $label => $path) {
            $m = $this->measure($path);
            $mounts[$label] = $m;
            if ($m === null) {
                $issues['disk-unavailable:'.$label] = "$label: kettaruumi ei saanud mõõta.";
                continue;
            }

            $severity = $m['percent'] >= $critical ? 'kriitiline' : ($m['percent'] >= $warning ? 'hoiatus' : null);
            if ($severity !== null) {
                $pct = round($m['percent'], 1);
                $issues['disk:'.$label.':'.$severity] = "$label: {$pct}% kasutusel ($severity).";
            }
        }
        $delta = $currentBytes !== null && $previousBytes !== null ? $currentBytes - $previousBytes : null;
        if ($delta !== null && $delta > 0 && $delta >= (int) config('disk-health.growth_bytes')) {
            $issues['db-growth'] = sprintf('PostgreSQL kasvas viimase 24 tunni jooksul %.2f GiB.', $delta / 1073741824);
        }

        return ['mounts' => $mounts, 'database_bytes' => $currentBytes, 'growth_bytes' => $delta, 'issues' => $issues];
    }

    public function assertSpace(int $expectedBytes = 0, array $extraPaths = []): void
    {
        $reserve = (int) config('disk-health.minimum_free_bytes', 1073741824);
        foreach (array_unique(array_merge(array_values($this->paths()), array_values($extraPaths))) as $path) {
            $m = $this->measure($path);
            if ($m === null || $m['free'] - $expectedBytes < $reserve
                || 100 * (1 - ($m['free'] - $expectedBytes) / $m['total']) >= (int) config('disk-health.critical_percent', 90)) {
                throw new RuntimeException("Tööd ei alustatud: vaba kettaruumi ei saa kinnitada või seda pole piisavalt ($path).");
            }
        }
    }

    public function assertSeparateBackupTarget(string $source, string $target, int $expectedBytes): void
    {
        if (is_file($source)) {
            $source = dirname($source);
        }
        $from = @stat($source);
        $to = @stat($target);
        if (!$from || !$to || $from['dev'] === $to['dev']) {
            throw new RuntimeException('Varukoopia nõuab olemasolevat kausta eraldi kettal.');
        }
        $this->assertSpace($expectedBytes, [$target]);
    }
}
