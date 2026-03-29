<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('license_device_blocks', function (Blueprint $table): void {
            $table->foreignId('blocked_by_user_id')
                ->nullable()
                ->after('reason')
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('license_device_blocks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('blocked_by_user_id');
        });
    }
};
