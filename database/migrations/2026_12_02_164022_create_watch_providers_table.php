<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('watch_providers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('title_id')->constrained()->cascadeOnDelete();
            $table->char('region', 2);
            $table->string('provider_name');
            $table->string('provider_logo_path')->nullable();
            $table->enum('provider_type', ['flatrate', 'rent', 'buy', 'free', 'ads']);
            $table->timestamp('tmdb_fetched_at')->nullable();
            $table->timestamps();

            $table->index(['title_id', 'region']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watch_providers');
    }
};
