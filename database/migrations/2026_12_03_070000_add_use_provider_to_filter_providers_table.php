<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a filter_providers row be kept (for the record, and so a later
 * filter-providers:sync re-run doesn't just re-add it) but hidden from the
 * live site's filter buttons - e.g. a service that got discovered by the
 * sync command but isn't worth showing (one title, an odd regional-only
 * channel bundle that slipped past the US region filter, etc.). Defaults
 * true so every existing/newly-discovered row stays visible until someone
 * explicitly turns one off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('filter_providers', function (Blueprint $table) {
            $table->boolean('use_provider')->default(true)->after('display_order');
        });
    }

    public function down(): void
    {
        Schema::table('filter_providers', function (Blueprint $table) {
            $table->dropColumn('use_provider');
        });
    }
};
