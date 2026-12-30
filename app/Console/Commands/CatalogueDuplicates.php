<?php

namespace App\Console\Commands;

use App\Storage\DocumentStore;
use Illuminate\Console\Command;

final class CatalogueDuplicates extends Command
{
    protected $signature = 'catalogue:duplicates';

    protected $description = 'Report duplicate catalogue IDs without modifying documents';

    public function handle(DocumentStore $store): int
    {
        $duplicates = [];
        foreach (['anime', 'manga', 'people', 'characters', 'producers', 'clubs', 'news', 'articles'] as $family) {
            $seen = [];
            foreach ($store->scan($family, true) as $row) {
                $id = $row['mal_id'] ?? null;
                if (!is_int($id) || $id < 1) {
                    continue;
                }
                if (isset($seen[$id])) {
                    $duplicates[$family][$id] = true;
                }
                $seen[$id] = true;
            }
        }
        $this->line(json_encode(array_map('array_keys', $duplicates), JSON_THROW_ON_ERROR));

        return $duplicates ? 1 : 0;
    }
}
