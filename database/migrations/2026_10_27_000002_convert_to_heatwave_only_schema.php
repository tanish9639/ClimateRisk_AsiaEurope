<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('climate_projections');
        Schema::dropIfExists('risk_assessments');

        if (! Schema::hasTable('climate_observations')) {
            return;
        }

        $remove = array_filter([
            'precipitation_mm', 'temperature_anomaly_c', 'heatwave_days',
            'drought_index', 'heavy_rainfall_days',
        ], fn (string $column): bool => Schema::hasColumn('climate_observations', $column));
        if ($remove) {
            Schema::table('climate_observations', fn (Blueprint $table) => $table->dropColumn($remove));
        }
        Schema::table('climate_observations', function (Blueprint $table): void {
            if (! Schema::hasColumn('climate_observations', 'maximum_temperature_c')) $table->decimal('maximum_temperature_c', 7, 3)->nullable();
            if (! Schema::hasColumn('climate_observations', 'minimum_temperature_c')) $table->decimal('minimum_temperature_c', 7, 3)->nullable();
            if (! Schema::hasColumn('climate_observations', 'hot_day')) $table->boolean('hot_day')->nullable();
        });
    }

    public function down(): void
    {
        // This migration intentionally removes unsupported hazards and is not reversible.
    }
};
