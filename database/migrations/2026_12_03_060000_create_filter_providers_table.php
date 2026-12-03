<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ordered list of streaming services offered as a "filter by service"
 * option on the watchlist. Deliberately a real table, not a hardcoded
 * frontend array - the planned admin dashboard will just need CRUD on top
 * of this, nothing to re-architect once that exists. Matching a title to
 * one of these names (watch_providers family-prefix match, or an exact
 * title_links provider match) lives in Title::matchedProviders(), not here
 * - this table is just the curated "these are worth showing a filter
 * button for" list, separate from whatever provider names TMDB happens to
 * report.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('filter_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });

        DB::table('filter_providers')->insert([
            ['name' => 'Netflix', 'display_order' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Apple TV', 'display_order' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('filter_providers');
    }
};
