<?php

namespace Tests\Feature;

use App\Console\Commands\DiskHealthCheck;
use App\Lib\Health\DiskHealth;
use App\Mail\DiskHealthMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class DiskHealthCheckTest extends TestCase
{
    public function test_full_disk_and_database_growth_alert_once_until_state_changes(): void
    {
        config([
            'cache.default' => 'array',
            'disk-health.paths' => ['Test' => '/fake'],
            'disk-health.growth_bytes' => 100,
            'mail.admin.address' => 'alerts@example.test',
        ]);
        Mail::fake();
        $probe = new class extends DiskHealth {
            public int $free = 100;
            public int $size = 200;

            public function measure(string $path): ?array
            {
                return ['free' => $this->free, 'total' => 1000, 'percent' => (1000 - $this->free) / 10];
            }

            public function databaseBytes(): ?int
            {
                return $this->size;
            }
        };
        $this->instance(DiskHealth::class, $probe);
        Cache::put(DiskHealthCheck::SAMPLES, [now()->subDay()->subMinute()->timestamp => 90]);
        $this->artisan('app:disk-health')->assertExitCode(1);
        $this->assertSame(110, Cache::get(DiskHealthCheck::SNAPSHOT)['growth_bytes']);
        $this->assertArrayHasKey('disk:Test:kriitiline', Cache::get(DiskHealthCheck::SNAPSHOT)['issues']);
        $probe->free = 90;
        $probe->size = 230;
        $this->artisan('app:disk-health')->assertExitCode(1);
        Mail::assertSentCount(1);

        $probe->free = 500;
        $probe->size = 140;
        $this->artisan('app:disk-health')->assertExitCode(0);
        Mail::assertSentCount(2);
        Mail::assertSent(DiskHealthMail::class, fn ($mail) => $mail->recovered);
    }

    public function test_large_recheck_refuses_before_work_when_disk_is_full(): void
    {
        config(['disk-health.paths' => ['Test' => '/fake'], 'disk-health.minimum_free_bytes' => 50]);
        $this->instance(DiskHealth::class, new class extends DiskHealth {
            public function measure(string $path): ?array
            {
                return ['free' => 5, 'total' => 1000, 'percent' => 99.5];
            }
        });
        $this->artisan('app:recheck-daemon')->expectsOutputToContain('Tööd ei alustatud')->assertExitCode(1);
    }

    public function test_backup_cannot_use_the_same_filesystem(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('eraldi kettal');
        (new DiskHealth)->assertSeparateBackupTarget(sys_get_temp_dir(), sys_get_temp_dir(), 8);
    }
}
