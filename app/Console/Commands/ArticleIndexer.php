<?php

namespace App\Console\Commands;

final class ArticleIndexer extends EditorialIndexer
{
    protected $signature = 'indexer:articles {--pages=1} {--tag=} {--hydrate=} {--id=} {--resume} {--failed} {--search-only}';

    protected $description = 'Refresh pinned and recent featured articles or a detail record';

    protected string $family = 'articles';
}
