<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;

final class IndexLeases
{
    public static function slots(): int
    {
        return max(1, min(64, (int) config('jikan.index_workers')));
    }

    /**
     * @template T
     *
     * @param  Closure(Closure():void):T  $work
     * @return T
     */
    public function run(string $url, int $timeout, Closure $work): mixed
    {
        $ttl = max(1, $timeout) + 15;
        $key = hash('sha256', $url);
        $job = Cache::lock('index:job:'.$key, $ttl);
        if (!$job->get()) {
            throw new ConnectionException('Entry already leased');
        }
        try {
            for ($i = 0; $i < self::slots(); $i++) {
                $slot = Cache::lock('index:slot:'.$i, $ttl);
                if (!$slot->get()) {
                    continue;
                }
                $beat = 'index:heartbeat:'.$i;
                $worker = bin2hex(random_bytes(8));
                $last = 0;
                $pulse = static function () use (&$last, $worker, $key, $ttl, $beat): void {
                    $now = now()->getTimestamp();
                    if ($now - $last >= 5) {
                        Cache::put($beat, ['worker' => $worker, 'job' => $key, 'last_seen' => $now], $ttl);
                        $last = $now;
                    }
                };
                try {
                    $pulse();

                    return $work($pulse);
                } finally {
                    try {
                        if ((Cache::get($beat)['worker'] ?? null) === $worker) {
                            Cache::forget($beat);
                        }
                    } finally {
                        $slot->release();
                    }
                }
            }
            throw new ConnectionException('All index worker slots are busy');
        } finally {
            $job->release();
        }
    }
}
