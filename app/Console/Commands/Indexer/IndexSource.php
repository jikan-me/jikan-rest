<?php

namespace App\Console\Commands\Indexer;

final class IndexSource
{
    /** @return array<array-key,mixed> */
    public static function read(string $url): array
    {
        $body = file_get_contents($url);
        if ($body === false) {
            throw new \RuntimeException('Unable to read index source');
        }
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \UnexpectedValueException('Expected an index object or list');
        }

        return $decoded;
    }
}
