<?php

namespace App\Console\Commands\Indexer;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** One writer per shard. A single unsharded retry can drain all finished shards. */
final class RetryLedger
{
    /** @var array<string, array<int, true>> */
    private array $pending = [];

    private string $path;

    public function __construct(string $key, int $shard, int $shards, bool $retry)
    {
        $base = "indexer/indexer_{$key}";
        $this->path = $base.($shards > 1 ? ".shard{$shard}" : '').'.failed';
        $paths = [$this->path];
        if ($retry && $shards === 1) {
            foreach (Storage::files('indexer') as $path) {
                if (preg_match('~^'.preg_quote($base, '~').'\.shard[0-9]+\.failed$~D', $path)) {
                    $paths[] = $path;
                }
            }
        }
        foreach ($paths as $path) {
            if (Storage::exists($path)) {
                $ids = json_decode((string) Storage::get($path), true, flags: JSON_THROW_ON_ERROR);
                $this->pending[$path] = array_fill_keys(array_map('intval', $ids), true);
            }
        }
    }

    /** @return list<int> */
    public function ids(): array
    {
        $ids = [];
        foreach ($this->pending as $set) {
            $ids += $set;
        }

        return array_keys($ids);
    }

    public function failed(int $id): void
    {
        foreach ($this->pending as $set) {
            if (isset($set[$id])) {
                return;
            }
        }
        $this->pending[$this->path][$id] = true;
        $this->save($this->path);
    }

    public function succeeded(int $id): void
    {
        foreach ($this->pending as $path => $set) {
            if (isset($set[$id])) {
                unset($this->pending[$path][$id]);
                $this->save($path);
            }
        }
    }

    private function save(string $path): void
    {
        $json = json_encode(array_keys($this->pending[$path]), JSON_THROW_ON_ERROR);
        if (!Storage::put($path, $json)) {
            throw new RuntimeException("Cannot persist retries to {$path}");
        }
    }
}
