<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('license_activations')) {
            return;
        }

        if (Schema::hasColumn('license_activations', 'environment_bucket')) {
            return;
        }

        Schema::table('license_activations', function (Blueprint $table): void {
            $table->string('environment_bucket', 16)->default('nonprod')->after('environment');
        });

        $prodNames = ['production', 'prod', 'prd'];

        foreach (DB::table('license_activations')->orderBy('id')->cursor() as $row) {
            $e = strtolower(trim((string) $row->environment));
            $bucket = in_array($e, $prodNames, true) ? 'prod' : 'nonprod';
            DB::table('license_activations')->where('id', $row->id)->update(['environment_bucket' => $bucket]);
        }

        $duplicateKeys = DB::table('license_activations')
            ->selectRaw('license_id, environment_bucket, device_fingerprint, COUNT(*) as c')
            ->groupBy('license_id', 'environment_bucket', 'device_fingerprint')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateKeys as $key) {
            $ids = DB::table('license_activations')
                ->where('license_id', $key->license_id)
                ->where('environment_bucket', $key->environment_bucket)
                ->where('device_fingerprint', $key->device_fingerprint)
                ->orderByDesc('last_seen_at')
                ->orderByDesc('id')
                ->pluck('id');

            $keep = $ids->shift();
            if ($keep === null) {
                continue;
            }
            DB::table('license_activations')->whereIn('id', $ids->all())->delete();
        }

        Schema::table('license_activations', function (Blueprint $table): void {
            $table->dropUnique('license_activation_unique');
        });

        Schema::table('license_activations', function (Blueprint $table): void {
            $table->unique(
                ['license_id', 'environment_bucket', 'device_fingerprint'],
                'license_activation_bucket_unique'
            );
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('license_activations')) {
            return;
        }

        if (! Schema::hasColumn('license_activations', 'environment_bucket')) {
            return;
        }

        Schema::table('license_activations', function (Blueprint $table): void {
            $table->dropUnique('license_activation_bucket_unique');
        });

        Schema::table('license_activations', function (Blueprint $table): void {
            $table->dropColumn('environment_bucket');
        });

        Schema::table('license_activations', function (Blueprint $table): void {
            $table->unique(['license_id', 'app_url', 'device_fingerprint'], 'license_activation_unique');
        });
    }
};
