<?php

namespace App\Console\Commands;

use App\Storage\DocumentStore;
use App\Support\AliasNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\Collection;
use MongoDB\Laravel\Connection;

class DataQuality extends Command
{
    protected $signature = 'jikan:data-quality
                            {--aliases : Compare anime and manga title fields with their typed aliases}
                            {--json : Emit machine-readable output}
                            {--limit=5 : Sample issue ids per check}
                            {--baseline= : JSON baseline; only counts above it fail}
                            {--write-baseline= : Write the current counts to this path}';

    protected $description = 'Report duplicate ids and broken cross-collection references';

    /** @var array<int, array<string, mixed>> */
    private array $issues = [];

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));

        foreach (['anime', 'manga', 'characters', 'people', 'producers', 'clubs', 'magazines', 'users'] as $collection) {
            $this->duplicates($collection, $limit);
        }

        $this->references('anime', 'genres', 'genres_anime', $limit, ['explicit_genres_anime']);
        $this->references('anime', 'explicit_genres', 'explicit_genres_anime', $limit);
        $this->references('anime', 'themes', 'themes_anime', $limit);
        $this->references('anime', 'demographics', 'demographics_anime', $limit);
        $this->references('anime', 'producers', 'producers', $limit);
        $this->references('anime', 'studios', 'producers', $limit);
        $this->references('anime', 'licensors', 'producers', $limit);

        $this->references('manga', 'genres', 'genres_manga', $limit, ['explicit_genres_manga']);
        $this->references('manga', 'explicit_genres', 'explicit_genres_manga', $limit);
        $this->references('manga', 'themes', 'themes_manga', $limit);
        $this->references('manga', 'demographics', 'demographics_manga', $limit);
        $this->references('manga', 'serializations', 'magazines', $limit);

        if ($this->option('aliases')) {
            $this->aliases('anime', $limit);
            $this->aliases('manga', $limit);
        }

        if ($writeBaseline = $this->option('write-baseline')) {
            $checks = collect($this->issues)->mapWithKeys(fn (array $issue): array => [$issue['check'] => $issue['count']])->all();
            file_put_contents($writeBaseline, json_encode(['checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
            $this->info("Baseline written to {$writeBaseline}.");

            return 0;
        }

        if ($baselinePath = $this->option('baseline')) {
            if (!is_file($baselinePath)) {
                $this->error("Baseline not found: {$baselinePath}");

                return 2;
            }

            $baseline = json_decode((string) file_get_contents($baselinePath), true);
            $known = (array) ($baseline['checks'] ?? []);
            $this->issues = array_values(array_filter(
                $this->issues,
                fn (array $issue): bool => $issue['count'] > (int) ($known[$issue['check']] ?? 0)
            ));
        }

        if ($this->option('json')) {
            $this->line(json_encode($this->issues, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } elseif ($this->issues === []) {
            $this->info('No data-quality issues found.');
        } else {
            $this->table(['Check', 'Count', 'Sample'], array_map(fn (array $issue): array => [
                $issue['check'],
                $issue['count'],
                json_encode($issue['sample']),
            ], $this->issues));
        }

        return $this->issues === [] ? 0 : 1;
    }

    private function aliases(string $collection, int $limit): void
    {
        $fields = ['Default' => 'title', 'English' => 'title_english', 'Japanese' => 'title_japanese'];
        $projection = array_fill_keys(['mal_id', 'titles', ...array_values($fields)], 1);
        $sample = [];
        $count = 0;
        $cursor = app(DocumentStore::class)->scan($collection);
        foreach ($cursor as $row) {
            $byType = [];
            foreach ((array) ($row['titles'] ?? []) as $entry) {
                $type = $entry['type'] ?? null;
                $value = $entry['title'] ?? null;
                if (is_string($type) && isset($fields[$type]) && is_string($value) && trim($value) !== '') {
                    $byType[$type][] = $value;
                }
            }
            foreach ($byType as $type => $titles) {
                $field = $fields[$type];
                $value = $row[$field] ?? null;
                if (!is_string($value) || trim($value) === '') {
                    continue;
                }
                $variants = AliasNormalizer::variants($value);
                foreach ($titles as $title) {
                    if (trim($value) === trim($title) || array_intersect($variants, AliasNormalizer::variants($title))) {
                        continue 2;
                    }
                }
                $count++;
                if (count($sample) < $limit) {
                    $sample[] = ['source' => (int) ($row['mal_id'] ?? 0), 'field' => $field];
                }
            }
        }
        if ($count > 0) {
            $this->issues[] = ['check' => "alias_mismatch:{$collection}.titles", 'count' => $count, 'sample' => $sample];
        }
    }

    private function duplicates(string $collectionName, int $limit): void
    {
        if (config('database.default') !== 'mongodb') {
            $ids = app(DocumentStore::class)->query($collectionName)->pluck('mal_id')->countBy()->filter(fn ($n) => $n > 1)->keys()->sort()->values();
            if ($ids->isNotEmpty()) {
                $this->issues[] = ['check' => "duplicates:{$collectionName}.mal_id", 'count' => $ids->count(), 'sample' => $ids->take($limit)->all()];
            }

            return;
        }
        $collection = $this->collection($collectionName);
        $duplicates = $collection->aggregate([
            ['$group' => ['_id' => '$mal_id', 'count' => ['$sum' => 1]]],
            ['$match' => ['count' => ['$gt' => 1]]],
            ['$facet' => [
                'total' => [['$count' => 'groups']],
                'sample' => [['$sort' => ['_id' => 1]], ['$limit' => $limit]],
            ]],
        ])->toArray()[0];

        $count = (int) ($duplicates['total'][0]['groups'] ?? 0);
        if ($count > 0) {
            $this->issues[] = [
                'check' => "duplicates:{$collectionName}.mal_id",
                'count' => $count,
                'sample' => array_map(fn ($row) => (int) $row['_id'], (array) $duplicates['sample']),
            ];
        }
    }

    /**
     * @param  string[]  $alsoAccept  extra collections whose mal_id also satisfies the reference
     */
    private function references(string $sourceCollection, string $field, string $referenceCollection, int $limit, array $alsoAccept = []): void
    {
        $referenceIds = array_flip(array_map('intval', app(DocumentStore::class)->query($referenceCollection)->pluck('mal_id')->all()));
        foreach ($alsoAccept as $extraCollection) {
            $referenceIds += array_flip(array_map('intval', app(DocumentStore::class)->query($extraCollection)->pluck('mal_id')->all()));
        }
        $broken = [];
        $count = 0;

        $cursor = app(DocumentStore::class)->scan($sourceCollection);
        foreach ($cursor as $document) {
            foreach ((array) ($document[$field] ?? []) as $reference) {
                $id = is_array($reference) || $reference instanceof \ArrayAccess
                    ? (int) ($reference['mal_id'] ?? 0)
                    : (int) $reference;
                if ($id > 0 && !isset($referenceIds[$id])) {
                    $count++;
                    if (count($broken) < $limit) {
                        $broken[] = ['source' => (int) $document['mal_id'], 'missing' => $id];
                    }
                }
            }
        }

        if ($count > 0) {
            $this->issues[] = [
                'check' => "broken_ref:{$sourceCollection}.{$field}->{$referenceCollection}",
                'count' => $count,
                'sample' => $broken,
            ];
        }
    }

    private function collection(string $name): Collection
    {
        /** @var Connection $connection */
        $connection = DB::connection('mongodb');

        return $connection->getDatabase()->selectCollection($name);
    }
}
