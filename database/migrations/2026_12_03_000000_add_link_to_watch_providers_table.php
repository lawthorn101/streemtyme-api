<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('watch_providers', function (Blueprint $table) {
            $table->string('link')->nullable()->after('provider_type');
        });
    }

    public function down(): void
    {
        Schema::table('watch_providers', function (Blueprint $table) {
            $table->dropColumn('link');
        });
    }
};
