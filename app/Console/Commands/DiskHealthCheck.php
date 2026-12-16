<?php

namespace App\Console\Commands;

use App\Lib\Health\DiskHealth;
use App\Mail\DiskHealthMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DiskHealthCheck extends Command
{
    public const SNAPSHOT = 'disk-health:snapshot';
    public const LAST_ALERT = 'disk-health:last-alert';
    public const SAMPLES = 'disk-health:samples';

    protected $signature = 'app:disk-health';
    protected $description = 'Check filesystems and PostgreSQL growth, alerting only on state changes';

    public function handle(DiskHealth $health): int
    {
        $now = now()->timestamp;
        $dbFailed = false;
        try {
            $bytes = $health->databaseBytes();
        } catch (Throwable $e) {
            report($e);
            $bytes = null;
            $dbFailed = true;
        }

        $cutoff = $now - 86400;
        $samples = array_filter(Cache::get(self::SAMPLES, []), static fn ($t) => $t >= $cutoff - 3600, ARRAY_FILTER_USE_KEY);
        ksort($samples, SORT_NUMERIC);
        $previous = null;
        foreach ($samples as $t => $size) {
            if ($t <= $cutoff) {
                $previous = $size;
            }
        }
        if ($bytes !== null) {
            $samples[$now] = $bytes;
            Cache::put(self::SAMPLES, $samples, now()->addDays(2));
        }
        $snapshot = $health->assess($bytes, $previous);
        $snapshot['checked_at'] = now()->toIso8601String();
        if ($dbFailed) {
            $snapshot['issues']['db-probe'] = 'PostgreSQL-i andmebaasi suurust ei saanud mõõta.';
        }
        Cache::forever(self::SNAPSHOT, $snapshot);

        foreach ($snapshot['issues'] as $message) {
            $this->warn($message);
        }
        $keys = array_keys($snapshot['issues']);
        sort($keys);
        $to = config('mail.admin.address');
        if ($to) {
            Cache::lock('disk-health:mail-lock', 120)->get(function () use ($to, $keys, $snapshot) {
                $previous = Cache::get(self::LAST_ALERT, []);
                if ($keys !== $previous) {
                    Mail::to($to)->send(new DiskHealthMail(array_values($snapshot['issues']), recovered: $keys === []));
                    Cache::forever(self::LAST_ALERT, $keys);
                }
            });
        }

        return $keys === [] ? self::SUCCESS : self::FAILURE;
    }
}
