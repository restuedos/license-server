<?php

use Illuminate\Database\Migrations\Migration;

/**
 * Historical migration name preserved for environments that already ran the original "add column" version.
 * Remote license status was removed; {@see 2026_03_28_160000_drop_last_status_checked_at_from_licenses_if_present} drops the column if present.
 */
return new class extends Migration
{
    public function up(): void
    {
        //
    }

    public function down(): void
    {
        //
    }
};
