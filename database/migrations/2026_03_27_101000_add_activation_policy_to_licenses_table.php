<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('licenses') || Schema::hasColumn('licenses', 'activation_policy')) {
            return;
        }

        Schema::table('licenses', function (Blueprint $table): void {
            $table->string('activation_policy', 32)->default('block_new')->after('max_activations');
        });
    }

    public function down(): void
    {
        Schema::table('licenses', function (Blueprint $table): void {
            $table->dropColumn('activation_policy');
        });
    }
};
