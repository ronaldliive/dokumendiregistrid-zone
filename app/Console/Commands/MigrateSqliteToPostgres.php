<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;

class MigrateSqliteToPostgres extends Command
{
    protected $signature = 'app:migrate-sqlite-to-postgres {sqlite : Path to a frozen SQLite database} {--batch=250} {--dry-run}';
    protected $description = 'Copy a frozen SQLite database to PostgreSQL in resumable transactions';

    public function handle(): int
    {
        $path = realpath($this->argument('sqlite'));
        if (!$path || !is_readable($path) || !is_file($path) || is_file($path.'-wal') && filesize($path.'-wal') > 0) {
            $this->error('Provide a readable SQLite file with all writers stopped and no uncheckpointed WAL.');
            return self::FAILURE;
        }
        try {
            $source = new PDO('sqlite:file:'.str_replace('%2F','/',rawurlencode($path)).'?mode=ro&immutable=1', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            $source->exec('PRAGMA query_only=ON');
            // Skip the migration ledger and all derived SQLite FTS tables.
            $tables = $source->query("select name from sqlite_master where type='table' and name not glob 'sqlite_*' and name <> 'migrations' and name not glob '*_fts*' and name not glob 'fts_*' order by name")->fetchAll(PDO::FETCH_COLUMN);
            if ($this->option('dry-run')) {
                foreach ($tables as $table) {
                    $this->line("$table: ".$source->query('select count(*) from '.$this->ident($table))->fetchColumn());
                }
                return self::SUCCESS;
            }
            $target = DB::connection();
            if ($target->getDriverName()!=='pgsql' || (int)$target->scalar('show server_version_num')<160000) {
                throw new \RuntimeException('PostgreSQL 16+ is required on the default connection.');
            }
            app(\App\Lib\Health\DiskHealth::class)->assertSpace((int)ceil(filesize($path)*1.5));
            $locked=$target->scalar("select pg_try_advisory_lock(792041664)");
            if (!$locked) throw new \RuntimeException('Another import is running.');
            try {
                $target->statement('create table if not exists sqlite_import_progress (source_key text not null, table_name text not null, last_row bigint not null, primary key(source_key,table_name))');
                $key=hash('sha256',$path.'|'.filesize($path).'|'.filemtime($path).'|'.$source->query('pragma schema_version')->fetchColumn());
                if ($target->table('sqlite_import_progress')->where('source_key','<>',$key)->exists()) {
                    throw new \RuntimeException('Target contains progress for a different source snapshot. Restore the original snapshot or create a fresh target.');
                }
                $known=$target->table('sqlite_import_progress')->where('source_key',$key)->exists();
                if (!$known) foreach ($tables as $table) {
                    if ($target->table($table)->exists()) throw new \RuntimeException("Expected an empty target table: $table.");
                }
                $batch=max(1,min(500,(int)$this->option('batch')));
                // Order tables by source foreign keys; self-references are restored in a second pass.
                $tables=$this->ordered($source,$tables);
                $matches=true;
                foreach ($tables as $table) {
                    $matches=$this->copyTable($source,$target,$key,$table,$batch) && $matches;
                }
                $this->line($matches ? 'Verification: MATCH (klapib)' : 'Verification: MISMATCH (ei klapi)');
                return $matches ? self::SUCCESS : self::FAILURE;
            } finally {
                $target->select('select pg_advisory_unlock(792041664)');
            }
        } catch (\Throwable $e) {
            // Avoid dumping SQL bindings (uploaded documents and other private data).
            $this->error($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException
                ? 'Database operation failed (SQLSTATE '.$e->getCode().'). Resume with the same snapshot after resolving the error.'
                : $e->getMessage());
            return self::FAILURE;
        }
    }

    private function ordered(PDO $source, array $tables): array
    {
        $waiting=array_fill_keys($tables,true);
        $ordered=[];
        while ($waiting) {
            $advanced=false;
            foreach (array_keys($waiting) as $table) {
                foreach ($source->query('pragma foreign_key_list('.$this->ident($table).')') as $fk) {
                    if ($fk['table']!==$table && isset($waiting[$fk['table']])) continue 2;
                }
                $ordered[]=$table;
                unset($waiting[$table]);
                $advanced=true;
            }
            if (!$advanced) throw new \RuntimeException('Circular foreign keys require a separate migration plan.');
        }
        return $ordered;
    }

    private function copyTable(PDO $source, $target, string $key, string $table, int $batch): bool
    {
        $quoted=$this->ident($table);
        // Tables have SQLite rowid, including application pivots without a primary key.
        $types=[];
        foreach ($target->select('select column_name, data_type from information_schema.columns where table_schema=current_schema() and table_name=?',[$table]) as $column) {
            $types[$column->column_name]=$column->data_type;
        }
        if (!$types) throw new \RuntimeException("Missing migrated target table: $table.");
        $keys=[];
        foreach ($source->query("pragma table_info($quoted)") as $column) {
            if ($column['pk']) $keys[(int)$column['pk']]=$column['name'];
            if (!isset($types[$column['name']])) throw new \RuntimeException("Missing target column in $table: ".$column['name']);
        }
        ksort($keys);
        $self=[];
        foreach ($source->query("pragma foreign_key_list($quoted)") as $fk) {
            if ($fk['table']===$table) $self[]=$fk['from'];
        }
        if ($self && !$keys) throw new \RuntimeException("Self-references without primary key: $table.");
        $progress=$target->table('sqlite_import_progress')->where(['source_key'=>$key,'table_name'=>$table]);
        $last=$progress->value('last_row') ?? PHP_INT_MIN;
        $cursor=$source->prepare("select rowid as __import_rowid, * from $quoted where rowid > ? order by rowid limit ?");
        while (true) {
            $cursor->bindValue(1,(int)$last,PDO::PARAM_INT);
            $cursor->bindValue(2,$batch,PDO::PARAM_INT);
            $cursor->execute();
            $rows=[];
            $bytes=0;
            while ($row=$cursor->fetch(PDO::FETCH_ASSOC)) {
                $rows[]=$row;
                foreach ($row as $value) if (is_string($value)) $bytes+=strlen($value);
                // Bound batches by size as well as row count; one large row may exceed the budget.
                if ($bytes>=16*1024*1024) break;
            }
            $cursor->closeCursor();
            if (!$rows) break;
            $last=end($rows)['__import_rowid'];
            $target->transaction(function () use ($target,$table,$rows,$keys,$types,$self,$last,$key) {
                foreach ($rows as $row) {
                    unset($row['__import_rowid']);
                    foreach ($self as $name) $row[$name]=null;
                    $row=$this->normalise($row,$types);
                    if ($keys) $target->table($table)->upsert([$row],array_values($keys));
                    else $target->table($table)->insert($row);
                }
                $target->table('sqlite_import_progress')->updateOrInsert(['source_key'=>$key,'table_name'=>$table],['last_row'=>$last]);
            });
        }
        if ($self) {
            // Idempotent pass after all parents exist, including references to larger IDs.
            $columns=implode(', ',array_map($this->ident(...),array_unique([...$keys,...$self])));
            foreach ($source->query("select $columns from $quoted") as $row) {
                $where=array_intersect_key($row,array_fill_keys($keys,true));
                $update=array_intersect_key($row,array_fill_keys($self,true));
                if (array_filter($update,fn($value)=>$value!==null)) $target->table($table)->where($where)->update($update);
            }
        }
        if (in_array('id',$keys,true)) {
            $sequence=$target->scalar("select pg_get_serial_sequence(?, 'id')",[$table]);
            if ($sequence) {
                $max=$target->table($table)->max('id');
                $target->select('select setval(?::regclass, ?, ?)',[$sequence,max(1,(int)$max),$max!==null && $max>0]);
            }
        }
        $from=(int)$source->query("select count(*) from $quoted")->fetchColumn();
        $to=$target->table($table)->count();
        $verified=$from===$to;
        // First/middle/last samples. Keyless tables compare complete sampled rows.
        foreach (array_unique([0,intdiv($from,2),max(0,$from-10)]) as $offset) {
            $sample=$source->query("select * from $quoted order by rowid limit 10 offset $offset")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($sample as $row) {
                $normal=$this->normalise($row,$types);
                $q=$target->table($table)->select(array_keys($row));
                $keysOrRow=$keys ? array_intersect_key($normal,array_fill_keys($keys,true)) : $normal;
                foreach ($keysOrRow as $column=>$value) $q=$q->where($column,$value);
                $actual=$q->first();
                if (!$actual || $this->checksum($normal,$types)!==$this->checksum((array)$actual,$types)) $verified=false;
            }
        }
        $this->line("$table: SQLite=$from PostgreSQL=$to ".($verified?'MATCH':'MISMATCH'));
        return $verified;
    }

    private function normalise(array $row,array $types): array
    {
        foreach ($row as $name=>$value) {
            if ($value===null) continue;
            $typ=$types[$name]??null;
            $row[$name]=match ($typ) {
                'boolean'=>in_array($value,[true,1,'1','t','true'],true),
                'date'=>substr((string)$value,0,10),
                'timestamp without time zone'=>str_replace('T',' ',substr((string)$value,0,19)),
                default=>$value,
            };
        }
        return $row;
    }

    private function checksum(array $row,array $types): string
    {
        $row=$this->normalise($row,$types);
        ksort($row);
        foreach ($row as $k=>$v) {
            if ($v!==null) $row[$k]=in_array($types[$k],['json','jsonb'],true)
                ? $this->canonicalJson(json_decode((string)$v,flags:JSON_THROW_ON_ERROR))
                : (string)$v;
        }
        return hash('sha256',json_encode($row, JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    }

    private function canonicalJson(mixed $value): mixed
    {
        if (is_object($value)) {
            $members=(array)$value;
            ksort($members);
            return (object)array_map($this->canonicalJson(...),$members);
        }
        return is_array($value) ? array_map($this->canonicalJson(...),$value) : $value;
    }

    private function ident(string $name): string
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/D',$name)) throw new \RuntimeException('Unexpected table or column identifier.');
        return '"'.$name.'"';
    }
}
