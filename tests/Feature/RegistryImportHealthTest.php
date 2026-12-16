<?php

namespace Tests\Feature;

use App\Lib\Fetcher\RMKFetcher;
use App\Lib\Import\ImportHealth;
use App\Mail\RecheckHealthMail;
use App\Models\Organisation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistryImportHealthTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://test-register.example/';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.admin.address' => 'admin@example.com']);
        $this->app->bind(ImportHealth::class, fn () => new class extends ImportHealth {
            public function registries(): array
            {
                return ['https://test-register.example/' => ['name' => 'Test', 'type' => 'delta-adr']];
            }
        });
    }

    private function source(int $status = 200, string $body = '<input name="documentTypes">'): void
    {
        Http::fake([self::URL . '*' => Http::response($body, $status)]);
    }

    private function state(array $data): void
    {
        DB::table('registry_import_health')->insert($data + ['registry_url' => self::URL, 'monitoring_since' => now()]);
    }

    public function test_stalled_import_warns_once(): void
    {
        $this->source();
        $this->state(['last_new_document_at' => now()->subDays(8)]);
        $this->artisan('app:import-health')->assertFailed();
        $this->artisan('app:import-health')->assertFailed();
        Mail::assertSent(RecheckHealthMail::class, 1);
        Mail::assertSent(RecheckHealthMail::class, fn ($mail) => str_contains($mail->problems[0], '7 päeva'));
    }

    public function test_403_warns(): void
    {
        $this->source(403, '');
        $this->artisan('app:import-health')->assertFailed();
        Mail::assertSent(RecheckHealthMail::class, fn ($mail) => str_contains($mail->problems[0], 'HTTP 403'));
    }

    public function test_unparseable_list_warns(): void
    {
        $this->source(200, '<title>Generic error</title>');
        $this->artisan('app:import-health')->assertFailed();
        Mail::assertSent(RecheckHealthMail::class, fn ($mail) => str_contains($mail->problems[0], 'parsida'));
    }

    public function test_repeated_fetch_failures_warn(): void
    {
        $this->source();
        $org = new Organisation(['registry_base_uri' => self::URL]);
        $health = app(ImportHealth::class);
        $health->recordFailure($org);
        $health->recordFailure($org);
        $this->artisan('app:import-health')->assertSuccessful();
        $health->recordFailure($org);
        $this->artisan('app:import-health')->assertFailed();
        Mail::assertSent(RecheckHealthMail::class, fn ($mail) => str_contains($mail->problems[0], '3 korda järjest'));
    }

    public function test_recent_import_is_healthy(): void
    {
        $this->source();
        $this->state(['last_success_at' => now(), 'last_new_document_at' => now()->subDay()]);
        $this->artisan('app:import-health')->assertSuccessful();
        Mail::assertNothingSent();
    }

    public function test_rmk_crosses_missing_ids_421365_through_421396_with_default_limit(): void
    {
        Http::fake(function ($request) {
            $id = (int) basename($request->url());
            return $id === 421397
                ? Http::response(['data' => ['id' => $id]])
                : Http::response(['data' => false]);
        });
        $org = new Organisation(['registry_base_uri' => 'https://adr.rmk.ee']);
        $seen = [];
        (new RMKFetcher($org))->enumerateForwards(421365, callback: function (array $data) use (&$seen) {
            $seen[] = $data['data']['id'];
        });
        $this->assertSame([421397], $seen);
        Http::assertSentCount(233);
    }
}
