<?php

namespace App\Console\Commands;

use App\Models\FilterProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Discover streaming (not buy/rent) provider names actually present in our
 * own watch_providers data and populate filter_providers from them, instead
 * of hand-picking a short starter list.
 *
 * TMDB/JustWatch report a lot of near-duplicate provider_name variants for
 * the same underlying service - add-on channel bundles ("Apple TV Amazon
 * Channel"), ad tiers ("Netflix Standard with Ads"), etc. Collapsing those
 * down to one filter option per real service uses a simple prefix
 * heuristic: sort all distinct names shortest-first, and any longer name
 * that starts with an already-seen shorter name plus a space is folded
 * into that shorter one ("Apple TV Plus" and "Apple TV Amazon Channel"
 * both fold into "Apple TV", once "Apple TV" itself is seen). This is a
 * heuristic, not a lookup table, so a future admin dashboard CRUD on
 * filter_providers is the right place to hand-correct anything it gets
 * wrong, not this command.
 *
 * rent/buy provider rows are deliberately excluded - "available to buy"
 * is handled by the separate Amazon Associates search links, not this
 * streaming-services filter.
 *
 * Also region-locked to US, same as the frontend (title-detail.ts's own
 * PROVIDER_REGION constant) - watch_providers stores every region TMDB
 * returns, not just the one this app actually shows, so an unfiltered scan
 * pulls in dozens of other countries' services (Sky, Canal+, JioHotstar,
 * Movistar Plus+, ...) that are never relevant here.
 */
class SyncFilterProviders extends Command
{
    protected $signature = 'filter-providers:sync {--apply : Write to filter_providers instead of just reporting}';

    protected $description = 'Discover streaming provider names from watch_providers and populate filter_providers.';

    protected const STREAMING_TYPES = ['flatrate', 'free', 'ads'];

    protected const REGION = 'US';

    public function handle(): int
    {
        $rows = DB::table('watch_providers')
            ->where('region', self::REGION)
            ->whereIn('provider_type', self::STREAMING_TYPES)
            ->selectRaw('provider_name, count(distinct title_id) as title_count')
            ->groupBy('provider_name')
            ->get()
            ->sortBy(fn ($row) => strlen($row->provider_name))
            ->values();

        if ($rows->isEmpty()) {
            $this->warn('No streaming watch_providers rows found - nothing to sync. (Titles only get watch_providers synced on-demand when viewed, so an empty/small catalog may just not have any yet.)');

            return self::SUCCESS;
        }

        $canonicalTitleCounts = [];
        $absorbedBy = [];

        foreach ($rows as $row) {
            $name = $row->provider_name;
            $base = $name;

            foreach (array_keys($canonicalTitleCounts) as $existingBase) {
                if (str_starts_with($name, $existingBase.' ')) {
                    $base = $existingBase;
                    break;
                }
            }

            $canonicalTitleCounts[$base] = ($canonicalTitleCounts[$base] ?? 0) + $row->title_count;
            if ($base !== $name) {
                $absorbedBy[$base][] = "{$name} ({$row->title_count})";
            }
        }

        arsort($canonicalTitleCounts);

        $existing = FilterProvider::pluck('id', 'name');
        $verb = $this->option('apply') ? 'Writing' : 'Would write';

        $this->info("=== {$verb} ".count($canonicalTitleCounts).' streaming service(s), by title count ===');

        $order = 0;
        foreach ($canonicalTitleCounts as $base => $titleCount) {
            $already = $existing->has($base) ? ' (already in filter_providers)' : ' (new)';
            $this->line(sprintf('  %-30s %5d title(s)%s', $base, $titleCount, $already));
            foreach ($absorbedBy[$base] ?? [] as $variant) {
                $this->line("      <- {$variant}");
            }

            if ($this->option('apply')) {
                FilterProvider::updateOrCreate(['name' => $base], ['display_order' => $order]);
            }
            $order++;
        }

        if (! $this->option('apply')) {
            $this->line("\nRe-run with --apply to write this list to filter_providers.");
        }

        return self::SUCCESS;
    }
}
