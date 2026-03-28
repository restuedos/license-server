<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('licenses', function (Blueprint $table): void {
            if (Schema::hasColumn('licenses', 'last_status_checked_at')) {
                $table->dropColumn('last_status_checked_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('licenses', function (Blueprint $table): void {
            if (! Schema::hasColumn('licenses', 'last_status_checked_at')) {
                $table->timestamp('last_status_checked_at')->nullable()->after('last_verified_at');
            }
        });
    }
};
