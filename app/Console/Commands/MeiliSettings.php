<?php

namespace App\Console\Commands;

use App\Anime;
use App\Character;
use App\Club;
use App\Magazine;
use App\Manga;
use App\Person;
use App\Producers;
use App\Profile;
use App\Search\FilterPlan;
use Illuminate\Console\Command;
use Meilisearch\Client;

final class MeiliSettings extends Command
{
    protected $signature = 'search:meili-settings';

    protected $description = 'Provision filterable and sortable fields for Meilisearch';

    public function handle(Client $client): int
    {
        if (config('scout.driver') !== 'meilisearch') {
            $this->error('Select Meilisearch first');

            return 1;
        }
        foreach ([new Anime, new Manga, new Person, new Character, new Club, new Producers, new Profile, new Magazine] as $model) {
            $task = $client->index($model->searchableAs())->updateSettings(['filterableAttributes' => FilterPlan::FILTERS, 'sortableAttributes' => FilterPlan::SORT, 'searchableAttributes' => $model->typesenseQueryBy()]);
            if ($client->waitForTask($task['taskUid'], 30000)['status'] !== 'succeeded') {
                $this->error('Settings failed for '.$model->searchableAs());

                return 1;
            }
        }

        return 0;
    }
}
