<?php

namespace App\Console\Commands;

use App\Editorial\EditorialCatalogue;
use Illuminate\Console\Command;

final class EditorialTags extends Command
{
    protected $signature = 'indexer:editorial-tags';

    protected $description = 'Refresh news and article tag directories';

    public function handle(EditorialCatalogue $catalogue): int
    {
        $catalogue->refresh('news', 'tags', 1, true);
        sleep(2);
        $catalogue->refresh('articles', 'tags', 1, true);

        return 0;
    }
}
