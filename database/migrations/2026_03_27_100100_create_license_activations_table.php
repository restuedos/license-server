<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('license_activations')) {
            return;
        }

        Schema::create('license_activations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->string('app_url');
            $table->string('environment', 64);
            $table->string('device_fingerprint', 128);
            $table->string('ip_address', 64)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['license_id', 'app_url', 'device_fingerprint'], 'license_activation_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_activations');
    }
};
