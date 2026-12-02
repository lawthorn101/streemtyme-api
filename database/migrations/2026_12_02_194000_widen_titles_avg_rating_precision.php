<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * titles.avg_rating was created as decimal(3,2), max 9.99 - but ratings
     * are on a 1-10 scale, and an average that rounds to exactly 10.00
     * overflows that column (found by a test where every rating was a 10).
     * decimal(4,2) allows up to 99.99, comfortably covering 10.00.
     *
     * Raw SQL rather than Blueprint::decimal()->change(), since that needs
     * doctrine/dbal, which isn't installed and isn't worth adding for one
     * column-width change.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE titles MODIFY avg_rating DECIMAL(4,2) NULL');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE titles MODIFY avg_rating DECIMAL(3,2) NULL');
    }
};
