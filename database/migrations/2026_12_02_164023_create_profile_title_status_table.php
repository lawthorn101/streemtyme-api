<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_title_status', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('title_id')->constrained()->cascadeOnDelete();
            $table->enum('status', ['plan_to_watch', 'watching', 'completed', 'dropped'])
                ->default('plan_to_watch');
            $table->boolean('is_favorite')->default(false);
            $table->timestamps();

            $table->unique(['profile_id', 'title_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_title_status');
    }
};
