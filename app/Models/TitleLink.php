<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A manually-curated deep link to a title on a streaming provider (Amazon,
 * Netflix, Apple, ...). Deliberately keyed by tmdb_id/type rather than
 * titles.id - titles is TMDB-cached content subject to TMDB's 6-month cache
 * cap and purge-on-termination duty, and this data is ours, not theirs, so
 * it must survive a future purge/re-import of the titles row it describes.
 */
class TitleLink extends Model
{
    protected $fillable = [
        'tmdb_id',
        'type',
        'provider',
        'url',
    ];
}
