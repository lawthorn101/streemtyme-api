<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('titles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tmdb_id');
            $table->enum('type', ['movie', 'tv']);
            $table->string('name');
            $table->text('overview')->nullable();
            $table->string('poster_path')->nullable();
            $table->string('backdrop_path')->nullable();
            $table->date('release_date')->nullable();
            $table->json('genres')->nullable();
            $table->string('status')->nullable();
            $table->unsignedSmallInteger('number_of_seasons')->nullable();
            $table->unsignedSmallInteger('number_of_episodes')->nullable();
            $table->unsignedSmallInteger('runtime')->nullable();
            $table->decimal('avg_rating', 3, 2)->nullable();
            $table->unsignedInteger('rating_count')->default(0);
            $table->timestamp('tmdb_last_fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['tmdb_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('titles');
    }
};
