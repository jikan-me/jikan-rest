<?php

namespace App\Console\Commands;

use App\Storage\CatalogueSchema;
use App\Storage\MongoStore;
use App\Storage\SqlStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;
use MongoDB\Laravel\Connection;
use RuntimeException;

final class MigrateStore extends Command
{
    protected $signature = 'jikan:migrate-store {--from=mongodb} {--to=} {--family=*} {--batch=250} {--apply} {--resume} {--verify-only} {--max-batches=0 : Pause after N committed batches}';

    protected $description = 'Preview or copy the Mongo catalogue to a dedicated SQL database';

    public function handle(MongoStore $source): int
    {
        $to = match ($this->option('to')) {
            'postgres','pgsql' => 'pgsql','sqlite' => 'sqlite',default => null
        };
        $size = filter_var($this->option('batch'), FILTER_VALIDATE_INT);
        $limit = filter_var($this->option('max-batches'), FILTER_VALIDATE_INT);
        if ($to === null || $this->option('from') !== 'mongodb' || !$size || $size < 1 || $size > 2000 || $limit === false || $limit < 0 || ($this->option('verify-only') && $this->option('apply')) || ($this->option('resume') && !$this->option('apply'))) {
            $this->error('Use --from=mongodb --to=postgres|sqlite, batch 1..2000. Resume requires --apply.');

            return 2;
        }
        if (!class_exists(Connection::class)) {
            $this->error('Migration needs the standard Composer profile with MongoDB support.');

            return 2;
        }
        /** @var Connection $connection */
        $connection = DB::connection('mongodb');
        $db = $connection->getDatabase();
        $names = [];
        foreach ($db->listCollectionNames() as $name) {
            if (preg_match('/^(?:anime|manga|people|characters?|clubs?|producers|users?|genres|demographics|explicit_genres|themes|magazines|recommendations|reviews|watch|profiles?|episodes?)(?:_[a-z0-9_]+)?$/D', $name)) {
                $names[] = $name;
            }
        }
        $families = $this->option('family') ?: $names;
        if (array_diff($families, $names)) {
            $this->error('Unknown or non-catalogue family.');

            return 2;
        }
        sort($families);
        $apply = $this->option('apply');
        foreach ($families as $family) {
            $this->line("$family ".$source->count($family));
        }
        if (!$apply && !$this->option('verify-only')) {
            $this->info('Dry run. No target writes.');

            return 0;
        }
        if ($to === 'sqlite') {
            $path = config('database.connections.sqlite.database');
            if ($apply && !file_exists($path) && !touch($path)) {
                throw new RuntimeException('SQLite path unavailable');
            }
        }
        $target = new SqlStore(DB::connection($to));
        if ($apply) {
            CatalogueSchema::install($target->db);
            $target->db->statement('CREATE TABLE IF NOT EXISTS jikan_copy_progress(family TEXT PRIMARY KEY, origin TEXT NOT NULL, copied BIGINT NOT NULL)');
        }
        $origin = hash('sha256', config('jikan.db_host').'|'.config('jikan.db_port').'|'.$db->getDatabaseName());
        $batches = 0;
        foreach ($families as $family) {
            $copied = 0;
            if ($apply) {
                $checkpoint = $target->db->table('jikan_copy_progress')->where('family', $family)->first();
                if (($checkpoint && (!$this->option('resume') || $checkpoint->origin !== $origin)) || (!$checkpoint && $target->count($family) > 0)) {
                    $this->error("Refusing to overwrite $family. Use a clean target or resume the same source.");

                    return 1;
                }
                $copied = (int) ($checkpoint->copied ?? 0);
            }
            $seen = 0;
            $pending = [];
            foreach ($source->scan($family) as $row) {
                $seen++;
                if (!$apply || $seen <= $copied) {
                    continue;
                }
                $pending[] = $row;
                if (count($pending) === $size) {
                    $this->commitBatch($target, $family, $origin, $pending, $seen);
                    $pending = [];
                    if ($limit && ++$batches >= $limit) {
                        $this->warn('Paused. Continue with --apply --resume.');

                        return 3;
                    }
                }
            }
            if ($pending) {
                $this->commitBatch($target, $family, $origin, $pending, $seen);
            }
            if ($seen !== $target->count($family) || $seen !== $source->count($family)) {
                $this->error("$family count mismatch. Check duplicate identities or source changes.");

                return 1;
            }
            foreach (LazyCollection::make(function () use ($source, $family) {
                foreach ($source->scan($family) as $item) {
                    yield $item;
                }
            })->chunk($size) as $chunk) {
                $expected = [];
                foreach ($chunk as $row) {
                    $expected[SqlStore::identity($family, $row)] = SqlStore::normalize($row);
                }
                $records = $target->db->table('jikan_documents')->where('family', $family)->whereIn('identity', array_keys($expected))->pluck('payload', 'identity');
                foreach ($expected as $identity => $data) {
                    $stored = $records->get($identity);
                    if (!is_string($stored) || $data !== SqlStore::decode($stored)) {
                        $this->error("Mismatch $family $identity");

                        return 1;
                    }
                }
            }
            $this->info("Verified $family ($seen)");
        }

        return 0;
    }

    /** @param list<array<string,mixed>> $rows */
    private function commitBatch(SqlStore $target, string $family, string $origin, array $rows, int $seen): void
    {
        $target->db->transaction(function () use ($target, $family, $origin, $rows, $seen) {
            foreach ($rows as $row) {
                $target->write($family, SqlStore::identity($family, $row), $row);
            }
            $target->db->table('jikan_copy_progress')->upsert([['family' => $family, 'origin' => $origin, 'copied' => $seen]], ['family'], ['copied']);
        });
        $this->line("$family committed $seen");
    }
}
