<?php

namespace App\Console\Commands\Indexer;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Keep the instance in scope until all checkpoint writes have finished. */
final class Checkpoint
{
    /** @var list<resource> */
    private array $handles = [];

    public function __construct(string $group, ?int $shard = null)
    {
        Storage::makeDirectory('indexer/locks');
        $this->lock($group, $shard === null ? LOCK_EX : LOCK_SH);
        if ($shard !== null) {
            $this->lock("$group.$shard", LOCK_EX);
        }
    }

    public function __destruct()
    {
        foreach (array_reverse($this->handles) as $handle) {
            fclose($handle);
        }
    }

    /** @param LOCK_SH|LOCK_EX $mode */
    private function lock(string $name, int $mode): void
    {
        $handle = fopen(Storage::path("indexer/locks/$name.lock"), 'c');
        if (!$handle || !flock($handle, $mode | LOCK_NB)) {
            throw new RuntimeException("Cannot lock checkpoint $name. Check for another worker or filesystem errors.");
        }
        $this->handles[] = $handle;
    }

    public static function write(string $path, string $data): void
    {
        $tmp = $path.'.'.bin2hex(random_bytes(8)).'.writing';
        try {
            if (!Storage::put($tmp, $data) || Storage::size($tmp) !== strlen($data) || !Storage::move($tmp, $path)) {
                throw new RuntimeException("Cannot save checkpoint $path");
            }
        } finally {
            if (Storage::exists($tmp)) {
                Storage::delete($tmp);
            }
        }
    }
}
