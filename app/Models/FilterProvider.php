<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The ordered list of streaming services offered as a "filter by service"
 * option on the watchlist (see the migration for why this is a real table).
 */
class FilterProvider extends Model
{
    protected $fillable = [
        'name',
        'domains',
        'display_order',
        'use_provider',
    ];

    protected function casts(): array
    {
        return [
            'domains' => 'array',
            'use_provider' => 'boolean',
        ];
    }

    public $timestamps = true;

    /**
     * Matches a user-submitted URL's host against every provider's
     * curated domains list and returns the provider name, or null if
     * none match - e.g. for a service not seeded in here yet. Matches by
     * suffix so a subdomain (www., tv.) still hits the registrable domain.
     */
    public static function matchUrl(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '') {
            return null;
        }

        foreach (static::query()->whereNotNull('domains')->get(['name', 'domains']) as $provider) {
            foreach ($provider->domains ?? [] as $domain) {
                $domain = strtolower($domain);

                if ($host === $domain || str_ends_with($host, ".{$domain}")) {
                    return $provider->name;
                }
            }
        }

        return null;
    }
}
