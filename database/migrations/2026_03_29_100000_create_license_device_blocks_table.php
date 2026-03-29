<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('license_device_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('license_id')->constrained('licenses')->cascadeOnDelete();
            $table->foreignId('license_activation_id')->nullable()->constrained('license_activations')->nullOnDelete();
            $table->string('device_fingerprint', 128);
            $table->string('environment_bucket', 16);
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->unique(
                ['license_id', 'device_fingerprint', 'environment_bucket'],
                'license_device_block_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_device_blocks');
    }
};
