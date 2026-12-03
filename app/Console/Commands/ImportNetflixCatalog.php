<?php

namespace App\Console\Commands;

use App\Models\Title;
use App\Services\Tmdb\TitleSyncService;
use App\Services\Tmdb\TmdbClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportNetflixCatalog extends Command
{
    protected $signature = 'netflix:import-catalog
        {--catalog-file= : Path to the JSON file produced by scripts/fetch-netflix-catalog.py}
        {--dry-run : Report matches without writing anything}
        {--limit= : Only process this many items per type, for a quick test run}';

    protected $description = 'Match every item in the Netflix catalog against TMDB (importing new titles as needed, not just ones already in our table) and write Netflix deep links for all of them.';

    protected const WON_TYPE_TO_OUR_TYPE = ['Movie' => 'movie', 'TV' => 'tv'];

    public function handle(TmdbClient $tmdb, TitleSyncService $sync): int
    {
        $path = $this->option('catalog-file');

        if (! $path || ! is_file($path)) {
            $this->error('Pass --catalog-file pointing at a JSON file from fetch-netflix-catalog.py.');

            return self::FAILURE;
        }

        $catalog = json_decode(file_get_contents($path), true);
        $dryRun = (bool) $this->option('dry-run');
        $limit = $this->option('limit') ? (int) $this->option('limit') : null;

        $ourTitles = $this->loadOurTitles();
        $this->info("Loaded {$ourTitles->count()} of our own titles to match against first.");

        $stats = ['matched' => 0, 'imported' => 0, 'skipped' => 0, 'errors' => 0];

        foreach (self::WON_TYPE_TO_OUR_TYPE as $wonType => $ourType) {
            $items = $catalog[$wonType] ?? [];
            if ($limit) {
                $items = array_slice($items, 0, $limit);
            }

            $this->info("\nProcessing {$wonType}: ".count($items).' item(s)');
            $bar = $this->output->createProgressBar(count($items));
            $bar->start();

            foreach ($items as $item) {
                $bar->advance();

                $year = $this->extractYear($item['year'] ?? null);
                if (! $year) {
                    continue;
                }

                $normalized = $this->normalizeTitle($item['title']);
                $key = "{$normalized}|{$year}|{$ourType}";

                try {
                    $tmdbId = $ourTitles->get($key);

                    if ($tmdbId) {
                        $stats['matched']++;
                    } else {
                        $tmdbId = $this->searchTmdb($tmdb, $item['title'], $year, $ourType, $normalized);

                        if (! $tmdbId) {
                            $stats['skipped']++;

                            continue;
                        }

                        if (! $dryRun) {
                            $sync->findOrFetchTitle($tmdbId, $ourType);
                        }
                        $stats['imported']++;
                    }

                    if (! $dryRun) {
                        $this->upsertLink($tmdbId, $ourType, $item['netflixlink']);
                    }
                } catch (Throwable $e) {
                    $stats['errors']++;
                    $this->newLine();
                    $this->warn("  error on \"{$item['title']}\": {$e->getMessage()}");
                }

                // Be polite to TMDB across a run this size - no published
                // hard rate limit any more, but no reason to hammer it.
                usleep(200_000);
            }

            $bar->finish();
            $this->newLine(2);
        }

        $this->info(sprintf(
            'Done. Matched existing: %d, imported new: %d, skipped (no good TMDB match): %d, errors: %d.',
            $stats['matched'],
            $stats['imported'],
            $stats['skipped'],
            $stats['errors']
        ));

        if ($dryRun) {
            $this->info('--dry-run: nothing written.');
        }

        return self::SUCCESS;
    }

    /**
     * @return \Illuminate\Support\Collection<string, int> normalized "name|year|type" => tmdb_id
     */
    protected function loadOurTitles(): \Illuminate\Support\Collection
    {
        return Title::query()
            ->select('tmdb_id', 'type', 'name', 'release_date')
            ->get()
            ->filter(fn (Title $title) => $title->release_date !== null)
            ->mapWithKeys(fn (Title $title) => [
                $this->normalizeTitle($title->name).'|'.$title->release_date->year.'|'.$title->type => $title->tmdb_id,
            ]);
    }

    protected function extractYear(?string $raw): ?int
    {
        if (! $raw) {
            return null;
        }

        return preg_match('/(\d{4})/', $raw, $matches) ? (int) $matches[1] : null;
    }

    protected function normalizeTitle(string $title): string
    {
        $title = mb_strtolower(trim($title));
        $title = preg_replace('/^(the|a|an)\s+/u', '', $title);
        $title = preg_replace('/[^a-z0-9]+/u', ' ', $title);

        return trim(preg_replace('/\s+/u', ' ', $title));
    }

    /**
     * Only trust a TMDB search result if its own normalized title matches
     * ours AND its release year is within a year of whats-on-netflix.com's
     * - an unchecked top result can easily be the wrong title entirely
     * (remakes, unrelated same-named works), and a wrong import is worse
     * than no import.
     */
    protected function searchTmdb(TmdbClient $tmdb, string $title, int $year, string $ourType, string $normalized): ?int
    {
        $results = $ourType === 'movie'
            ? ($tmdb->searchMovie($title)['results'] ?? [])
            : ($tmdb->searchTv($title)['results'] ?? []);

        foreach ($results as $result) {
            $resultTitle = $ourType === 'movie' ? ($result['title'] ?? '') : ($result['name'] ?? '');

            if ($this->normalizeTitle($resultTitle) !== $normalized) {
                continue;
            }

            $resultDate = $ourType === 'movie' ? ($result['release_date'] ?? null) : ($result['first_air_date'] ?? null);
            $resultYear = $resultDate ? (int) substr($resultDate, 0, 4) : null;

            if ($resultYear && abs($resultYear - $year) <= 1) {
                return $result['id'];
            }
        }

        return null;
    }

    protected function upsertLink(int $tmdbId, string $type, string $url): void
    {
        DB::table('title_links')->upsert(
            [[
                'tmdb_id' => $tmdbId,
                'type' => $type,
                'provider' => 'Netflix',
                'url' => $url,
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['tmdb_id', 'type', 'provider'],
            ['url', 'updated_at']
        );
    }
}
