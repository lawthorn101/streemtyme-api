<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('titles', function (Blueprint $table) {
            $table->string('imdb_rating')->nullable();
            $table->string('rotten_tomatoes_rating')->nullable();
            $table->string('metascore')->nullable();
            $table->timestamp('omdb_fetched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('titles', function (Blueprint $table) {
            $table->dropColumn(['imdb_rating', 'rotten_tomatoes_rating', 'metascore', 'omdb_fetched_at']);
        });
    }
};
