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
        'display_order',
    ];

    public $timestamps = true;
}
