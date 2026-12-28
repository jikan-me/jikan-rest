<?php

namespace App\Console\Commands;

use App\Anime;
use App\Character;
use App\Club;
use App\JikanApiSearchableModel;
use App\Magazine;
use App\Manga;
use App\Person;
use App\Producers;
use App\Profile;
use App\Search\FilterPlan;
use App\Storage\DocumentStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Meilisearch\Client as Meili;
use Meilisearch\Contracts\DocumentsQuery;
use Typesense\Client as Typesense;

final class ReconcileSearch extends Command
{
    protected $signature = 'search:reconcile {family} {--apply} {--rebuild} {--rollback}';

    protected $description = 'Audit and restore missing search documents or switch verified generations';

    public const MODELS = ['anime' => Anime::class, 'manga' => Manga::class, 'characters' => Character::class, 'people' => Person::class, 'producers' => Producers::class, 'clubs' => Club::class, 'magazines' => Magazine::class, 'users' => Profile::class];

    public function handle(DocumentStore $store): int
    {
        $family = $this->argument('family');
        $driver = config('scout.driver');
        if (!isset(self::MODELS[$family]) || !in_array($driver, ['typesense', 'meilisearch'], true) || ($this->option('rebuild') && $this->option('rollback'))) {
            return 2;
        }
        $model = new (self::MODELS[$family]);
        $lock = Cache::lock('search:reconcile:'.$driver.':'.$family, 7200);
        if (!$lock->get()) {
            return 2;
        }
        try {
            $live = $model->searchableAs();
            $path = $model->generationFile();
            $rebuild = $this->option('rebuild') && $this->option('apply');
            $rollback = $this->option('rollback');
            if ($rollback) {
                if (!$this->option('apply') || !is_file($path)) {
                    return 2;
                }
                $target = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR)['previous'];
                $this->ids($target);
                $this->activate($path, $target, $live);

                return 0;
            }
            $target = $rebuild ? $model->baseIndex().'_'.bin2hex(random_bytes(8)) : $live;
            if ($rebuild) {
                $this->createIndex($model, $target);
            }
            $existing = $this->ids($target);
            $expected = [];
            $batch = [];
            $missing = 0;
            foreach ($store->scan($family) as $row) {
                $id = (string) ($row['mal_id'] ?? '');
                if (!ctype_digit($id) || isset($expected[$id])) {
                    throw new \RuntimeException('Invalid or duplicate catalogue ID');
                }
                $expected[$id] = true;
                if (isset($existing[$id])) {
                    continue;
                }
                $missing++;
                if (!$this->option('apply')) {
                    continue;
                }
                $batch[] = $model->newFromBuilder($row)->toSearchableArray();
                if (count($batch) >= 100) {
                    $this->writeBatch($target, $batch);
                    $batch = [];
                }
            }
            if ($batch) {
                $this->writeBatch($target, $batch);
            }
            $extra = count(array_diff_key($existing, $expected));
            $this->line(json_encode(['missing' => $missing, 'extra' => $extra, 'source' => count($expected), 'target' => $target], JSON_THROW_ON_ERROR));
            if (!$this->option('apply')) {
                return $missing || $extra ? 1 : 0;
            }
            $actual = $this->ids($target);
            if (array_diff_key($expected, $actual) || array_diff_key($actual, $expected)) {
                return 1;
            }
            if ($rebuild) {
                if (!$expected) {
                    return 1;
                }
                $this->activate($path, $target, $live);
            }

            return 0;
        } finally {
            $lock->release();
        }
    }

    private function activate(string $path, string $target, string $live): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, json_encode(['active' => $target, 'previous' => $live], JSON_THROW_ON_ERROR));
        if (json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR)['active'] !== $target) {
            throw new \RuntimeException('Switch failed');
        }
    }

    private function createIndex(JikanApiSearchableModel $model, string $name): void
    {
        if (config('scout.driver') === 'typesense') {
            app(Typesense::class)->getCollections()->create(['name' => $name] + $model->getCollectionSchema());

            return;
        }
        $client = app(Meili::class);
        $this->waitTask($client->createIndex($name, ['primaryKey' => 'id'])['taskUid']);
        $this->waitTask($client->index($name)->updateSettings(['filterableAttributes' => FilterPlan::FILTERS, 'sortableAttributes' => FilterPlan::SORT, 'searchableAttributes' => $model->typesenseQueryBy()])['taskUid']);
    }

    private function waitTask(int $id): void
    {
        if (app(Meili::class)->waitForTask($id, 60000)['status'] !== 'succeeded') {
            throw new \RuntimeException('Meilisearch task failed');
        }
    }

    /** @param list<array<string,mixed>> $batch */
    private function writeBatch(string $name, array $batch): void
    {
        if (config('scout.driver') === 'typesense') {
            $result = app(Typesense::class)->getCollections()->{$name}->getDocuments()->import($batch, ['action' => 'upsert']);
            foreach ($result as $item) {
                if (empty($item['success'])) {
                    throw new \RuntimeException('Typesense import failed');
                }
            }
        } else {
            $this->waitTask(app(Meili::class)->index($name)->addDocuments($batch)['taskUid']);
        }
    }

    /** @return array<int|string,true> */
    private function ids(string $name): array
    {
        $ids = [];
        if (config('scout.driver') === 'typesense') {
            $raw = app(Typesense::class)->getCollections()->{$name}->getDocuments()->export(['include_fields' => 'id']);
            foreach (explode("\n", trim($raw)) as $line) {
                if ($line !== '') {
                    $ids[json_decode($line, true, 512, JSON_THROW_ON_ERROR)['id']] = true;
                }
            }
        } else {
            $offset = 0;
            do {
                $page = app(Meili::class)->index($name)->getDocuments((new DocumentsQuery)->setLimit(500)->setOffset($offset)->setFields(['id']));
                foreach ($page->getResults() as $doc) {
                    $ids[$doc['id']] = true;
                }
                $offset += 500;
            } while ($offset < $page->getTotal());
        }

        return $ids;
    }
}
