<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a user-submitted link (problem report, show request) be matched
 * back to a provider name without a separate hardcoded domain map - same
 * "real table, not a hardcoded array" reasoning as filter_providers itself.
 * Null/empty for a provider means we just can't auto-detect it yet; admin
 * review always has the raw URL to fall back on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('filter_providers', function (Blueprint $table) {
            $table->json('domains')->nullable()->after('name');
        });

        $seed = [
            'Amazon Prime Video' => ['amazon.com', 'primevideo.com'],
            'Apple TV' => ['tv.apple.com', 'apple.com'],
            'AMC' => ['amc.com', 'amcplus.com'],
            'Disney Plus' => ['disneyplus.com'],
            'HBO Max' => ['max.com', 'hbomax.com'],
            'Hulu' => ['hulu.com'],
            'MGM Plus' => ['mgmplus.com'],
            'Netflix' => ['netflix.com'],
            'Paramount Plus' => ['paramountplus.com'],
            'Peacock Premium' => ['peacocktv.com'],
        ];

        foreach ($seed as $name => $domains) {
            DB::table('filter_providers')->where('name', $name)->update(['domains' => json_encode($domains)]);
        }
    }

    public function down(): void
    {
        Schema::table('filter_providers', function (Blueprint $table) {
            $table->dropColumn('domains');
        });
    }
};
