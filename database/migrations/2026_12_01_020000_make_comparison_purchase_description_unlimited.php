<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Purchase descriptions were varchar(180); long text is now allowed (TEXT, ~64 KB). */
    public function up(): void
    {
        if (! Schema::hasTable('comparison_purchase_descriptions') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE comparison_purchase_descriptions MODIFY description TEXT NOT NULL');
    }

    public function down(): void
    {
        // Not reverted: shrinking back to varchar(180) would cut long descriptions.
    }
};
