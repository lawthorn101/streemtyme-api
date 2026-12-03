<?php

namespace App\Console\Commands;

use App\Models\Title;
use App\Services\Omdb\OmdbSyncService;
use App\Services\Tmdb\TitleSyncService;
use Illuminate\Console\Command;

class ResyncAllTitles extends Command
{
    protected $signature = 'titles:resync-all';

    protected $description = 'Force a fresh resync (TMDB details, watch providers, OMDb ratings) for every cached title';

    public function handle(TitleSyncService $sync, OmdbSyncService $omdbSync): int
    {
        $titles = Title::all(['id', 'tmdb_id', 'type']);
        $this->info("Resyncing {$titles->count()} title(s)...");

        foreach ($titles as $title) {
            $refreshed = $sync->findOrFetchTitle($title->tmdb_id, $title->type, force: true);
            $sync->syncWatchProviders($refreshed);

            if ($refreshed->imdb_id) {
                $omdbSync->syncRatings($refreshed);
            }

            $this->line("  [{$refreshed->id}] {$refreshed->name} - imdb_id={$refreshed->imdb_id} imdb={$refreshed->imdb_rating} rt={$refreshed->rotten_tomatoes_rating}");
        }

        $this->info('Done.');

        return self::SUCCESS;
    }
}
