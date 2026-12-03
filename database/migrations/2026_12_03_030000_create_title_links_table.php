<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('title_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('tmdb_id');
            $table->string('type');
            $table->string('provider');
            $table->string('url');
            $table->timestamps();

            $table->unique(['tmdb_id', 'type', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('title_links');
    }
};
