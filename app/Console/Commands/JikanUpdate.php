<?php

namespace App\Console\Commands;

use App\Operations\Readiness;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

final class JikanUpdate extends Command
{
    protected $signature = 'jikan:update {--check : Compare installed version with GitHub releases} {--preview : List pending local migrations}';

    protected $description = 'Read-only release and migration preview';

    public function handle(): int
    {
        if (!$this->option('check') && !$this->option('preview')) {
            $this->error('Specify --check and/or --preview. No changes are applied.');

            return 2;
        }
        $status = 0;
        if ($this->option('check')) {
            $channel = config('jikan.update_channel');
            $current = ltrim(config('app.version'), 'v');
            $pattern = '/^\d+\.\d+\.\d+(?:-[a-zA-Z0-9.-]+)?$/D';
            if (!in_array($channel, ['stable', 'beta'], true) || !preg_match($pattern, $current)) {
                $this->error('Invalid JIKAN_UPDATE_CHANNEL or APP_VERSION.');

                return 2;
            }
            try {
                $releases = Http::acceptJson()->timeout(10)->get('https://api.github.com/repos/jikan-me/jikan-rest/releases', ['per_page' => 100])->throw()->json();
                $latest = null;
                foreach ((array) $releases as $release) {
                    $tag = ltrim($release['tag_name'] ?? '', 'v');
                    if (!preg_match($pattern, $tag) || ($release['draft'] ?? true) || ($channel === 'stable' && (($release['prerelease'] ?? true) || str_contains($tag, '-')))) {
                        continue;
                    }
                    if ($latest === null || version_compare($tag, $latest, '>')) {
                        $latest = $tag;
                    }
                }
                if ($latest === null) {
                    throw new \RuntimeException;
                }
                $this->line("Installed $current, latest $channel $latest");
                $status = version_compare($current, $latest, '<') ? 1 : 0;
            } catch (Throwable) {
                $this->error('Release check unavailable.');
                $status = 2;
            }
        }
        if ($this->option('preview')) {
            try {
                $this->line('Pending local migrations '.json_encode(Readiness::pending(), JSON_THROW_ON_ERROR));
            } catch (Throwable) {
                $this->error('Migration preview unavailable.');

                return 2;
            }
        }

        return $status;
    }
}
