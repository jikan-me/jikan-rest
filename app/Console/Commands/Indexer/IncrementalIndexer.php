<?php

namespace App\Console\Commands\Indexer;

use App\Support\IndexerHttp;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class IncrementalIndexer extends Command
{
    private bool $cancelled = false;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'indexer:incremental {mediaType*}
    {--delay=3 : Set a delay between requests}
    {--resume : Resume from the last position}
    {--failed : Run only entries that failed to index last time}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Index or update only the anime/manga MAL ids that are new since the last run';

    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'mediaType' => ['The media type to index.', 'Valid values: anime, manga'],
        ];
    }

    /** @return list<int> */
    private function ids(mixed $values): array
    {
        if (!is_array($values)) {
            throw new RuntimeException('Missing ID list.');
        }
        $ids = [];
        foreach ($values as $value) {
            if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value) || (int) $value < 1) {
                throw new RuntimeException('Invalid ID in indexer state.');
            }
            $ids[] = (int) $value;
        }

        return $ids;
    }

    /** @return list<int> */
    private function snapshot(string $raw): array
    {
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        return array_values(array_unique(array_merge($this->ids($data['sfw'] ?? null), $this->ids($data['nsfw'] ?? null))));
    }

    private function save(string $file, string $data): void
    {
        if (!Storage::put($file.'.writing', $data) || !Storage::move($file.'.writing', $file)) {
            throw new RuntimeException('Unable to checkpoint indexer state.');
        }
    }

    private function runMedia(string $media): void
    {
        $base = "indexer/incremental/$media";
        $failed = $base.'_failed.json';
        $cursor = $base.'_resume.save';
        $pending = $base.'.json.tmp';
        $retry = $this->option('failed');
        $errors = Storage::exists($failed) ? $this->ids(json_decode((string) Storage::get($failed), true, 512, JSON_THROW_ON_ERROR)) : [];
        $errors = array_fill_keys($errors, true);
        $index = 0;
        if ($retry) {
            $ids = array_keys($errors);
        } else {
            $old = Storage::exists($base.'.json') ? $this->snapshot((string) Storage::get($base.'.json')) : [];
            if ($this->option('resume')) {
                if (!Storage::exists($pending)) {
                    $this->warn("No pending snapshot for $media.");

                    return;
                }
                $raw = (string) Storage::get($pending);
                $index = max(0, (int) Storage::get($cursor));
            } else {
                $raw = Http::timeout(30)->get("https://raw.githubusercontent.com/purarue/mal-id-cache/master/cache/{$media}_cache.json")->throw()->body();
            }
            $ids = array_values(array_diff($this->snapshot($raw), $old));
            if (!$this->option('resume')) {
                $this->save($cursor, '0');
                $this->save($pending, $raw);
            }
        }
        $count = count($ids);
        if ($index > $count) {
            $index = 0;
        }
        $this->info("$count $media entries available");
        for ($i = $index; $i < $count; $i++) {
            if ($this->cancelled) {
                return;
            }
            $id = $ids[$i];
            $this->info('Indexing/Updating '.($i + 1)."/$count $media [MAL ID: $id]");
            try {
                $response = app(IndexerHttp::class)->get(rtrim(config('app.url'), '/')."/v4/$media/$id", 60);
                $done = $response->status() === 404 || ($response->ok() && (int) $response->json('data.mal_id') === $id);
            } catch (ConnectionException) {
                $done = false;
            }
            if (!$done || isset($errors[$id])) {
                if ($done) {
                    unset($errors[$id]);
                } else {
                    $errors[$id] = true;
                    $this->warn("Failed to index $media $id");
                }
                $this->save($failed, json_encode(array_keys($errors), JSON_THROW_ON_ERROR));
            }
            if (!$retry) {
                $this->save($cursor, (string) ($i + 1));
            }
            if ($i + 1 < $count && !$this->cancelled) {
                sleep((int) $this->option('delay'));
            }
        }
        if (!$retry && !$this->cancelled) {
            if (!Storage::move($pending, $base.'.json')) {
                throw new RuntimeException('Unable to commit snapshot.');
            }
            Storage::delete($cursor);
        }
        $this->info(count($errors).' outstanding failures.');
    }

    public function handle(): int
    {
        // validate inputs
        $validator = Validator::make(
            [
                'mediaType' => $this->argument('mediaType'),
                'delay' => $this->option('delay'),
                'resume' => $this->option('resume'),
                'failed' => $this->option('failed'),
            ],
            [
                // `mediaType*` is an array argument: `in` rejects an array unless `array` is also
                // applied, so every valid invocation used to fail validation.
                'mediaType' => 'required|array',
                'mediaType.*' => 'in:anime,manga',
                'delay' => 'integer|min:1',
                'resume' => 'bool',
                'failed' => 'bool',
            ]
        );

        if ($validator->fails()) {
            $this->error($validator->errors()->toJson());

            return 1;
        }

        // Laravel has no `prohibited_with` rule (the old rules threw BadMethodCallException on
        // every run), and `prohibits` would treat a false flag as present, so check explicitly.
        if ($this->option('resume') && $this->option('failed')) {
            $this->error('--resume and --failed cannot be used together.');

            return 1;
        }

        // we want to handle signals from the OS
        $this->trap([SIGTERM, SIGQUIT, SIGINT], function (int $signal): void {
            $this->cancelled = true;
        });

        $this->cancelled = false;
        foreach ($this->argument('mediaType') as $media) {
            $this->runMedia($media);
            if ($this->cancelled) {
                return 127;
            }
        }

        return 0;
    }
}
