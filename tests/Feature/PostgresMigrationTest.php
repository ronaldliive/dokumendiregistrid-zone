<?php

namespace Tests\Feature;

use App\Lib\DB\SearchDialect;
use App\Lib\Health\DiskHealth;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Tests\TestCase;

class PostgresMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function postgres(): void
    {
        if (DB::getDriverName()!=='pgsql') $this->markTestSkipped('PostgreSQL CI only');
    }

    public function test_generated_search_updates_after_insert_and_update(): void
    {
        $this->postgres();
        $org=DB::table('organisations')->insertGetId([
            'name'=>'Mock registry','slug'=>'mock-registry','registry_base_uri'=>'https://example.test/',
        ]);
        $id=DB::table('documents')->insertGetId([
            'organisation_id'=>$org,'title'=>'Värviline maja','reference'=>'DOC-1',
            'type'=>'Letter','registration_date'=>'2026-01-03','restriction'=>'Avalik',
            'original_id'=>'101','file_contents'=>'lõplik versioon',
        ]);
        $this->assertSame([$id],SearchDialect::query('"Värviline maja"')->pluck('id')->all());
        $this->assertSame(1,SearchDialect::query('versioon')->count());
        DB::table('documents')->where('id',$id)->update(['file_contents'=>'muudetud tekst']);
        $this->assertSame(0,SearchDialect::query('versioon')->count());
        $this->assertSame(1,SearchDialect::query('muudetud')->count());
        $this->assertSame('2026',DB::table('documents')->selectRaw(SearchDialect::datePart('year').' as year')->where('id',$id)->value('year'));
    }

    public function test_migration_dry_run_resume_and_verification(): void
    {
        $this->postgres();
        $this->mock(DiskHealth::class)->shouldReceive('assertSpace')->twice();
        Schema::create('import_fixture',function (Blueprint $table) {
            $table->id();
            $table->text('label');
            $table->boolean('active');
        });
        Schema::create('import_pivot', fn (Blueprint $table) => $table->unsignedBigInteger('fixture_id'));
        $path=tempnam(sys_get_temp_dir(),'sqlite-fixture-');
        try {
            $db=new PDO('sqlite:'.$path);
            $db->exec("create table import_fixture(id integer primary key,label text,active integer); insert into import_fixture values(4,'õun',1),(5,'pirn',0); create table import_pivot(fixture_id integer not null); insert into import_pivot values(4),(4),(5)");
            unset($db);
            $digest=hash_file('sha256',$path);
            $this->artisan('app:migrate-sqlite-to-postgres',['sqlite'=>$path,'--dry-run'=>true])
                ->expectsOutput('import_fixture: 2')->assertSuccessful();
            $this->assertSame(0,DB::table('import_fixture')->count());
            foreach ([1,2] as $pass) {
                $this->artisan('app:migrate-sqlite-to-postgres',['sqlite'=>$path,'--batch'=>1])
                    ->expectsOutputToContain('Verification: MATCH')->assertSuccessful();
            }
            $this->assertSame(3,DB::table('import_pivot')->count());
            $this->assertSame(2,DB::table('import_fixture')->count());
            $this->assertSame($digest,hash_file('sha256',$path));
            $this->assertSame(6,DB::table('import_fixture')->insertGetId(['label'=>'uus','active'=>true]));
        } finally { @unlink($path); }
    }
}
