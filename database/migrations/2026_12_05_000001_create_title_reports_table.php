<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two kinds of user submission reviewed together in the admin panel:
 * 'problem' (something's wrong with an existing title's link - title_id
 * set, requested_title null) and 'request' (a show the user wants that
 * isn't in our catalog yet - title_id null, requested_title is the
 * free-text name they typed). profile_id, not user_id, matches how
 * notes/ratings/statuses are scoped elsewhere in this app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('title_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['problem', 'request']);
            $table->foreignId('title_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('requested_title')->nullable();
            $table->string('url')->nullable();
            $table->string('platform')->nullable();
            $table->text('description')->nullable();
            $table->enum('status', ['open', 'resolved', 'rejected'])->default('open');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('title_reports');
    }
};
