<?php

namespace App\Console\Commands;

use App\Services\Omdb\OmdbSyncService;
use App\Services\Tmdb\TitleSyncService;
use Illuminate\Console\Command;

class ImportTmdbTitle extends Command
{
    protected $signature = 'tmdb:import {tmdb_id : The TMDB numeric id} {type : movie or tv} {--force : Refresh even if not stale}';

    protected $description = 'Fetch a title (and, for TV, its first season + watch providers) from TMDB into the local cache';

    public function handle(TitleSyncService $sync, OmdbSyncService $omdbSync): int
    {
        $tmdbId = (int) $this->argument('tmdb_id');
        $type = $this->argument('type');

        if (! in_array($type, ['movie', 'tv'], true)) {
            $this->error('Type must be "movie" or "tv".');

            return self::FAILURE;
        }

        $title = $sync->findOrFetchTitle($tmdbId, $type, force: (bool) $this->option('force'));
        $this->info("Title cached: [{$title->id}] {$title->name} ({$type}, tmdb_id={$title->tmdb_id})");

        if ($type === 'tv') {
            $episodes = $sync->syncSeasonEpisodes($title, 1);
            $this->info("Season 1 episodes cached: {$episodes->count()}");
        }

        $sync->syncWatchProviders($title);
        $this->info('Watch providers cached: '.$title->watchProviders()->count());

        if ($title->imdb_id) {
            $omdbSync->syncRatings($title);
            $this->info("OMDb ratings cached: imdb={$title->imdb_rating} rt={$title->rotten_tomatoes_rating} metascore={$title->metascore}");
        }

        return self::SUCCESS;
    }
}
