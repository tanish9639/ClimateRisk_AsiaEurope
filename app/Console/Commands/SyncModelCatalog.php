<?php

namespace App\Console\Commands;

use App\Models\ModelVersion;
use Illuminate\Console\Command;

class SyncModelCatalog extends Command
{
    protected $signature = 'climate:sync-models {catalog : model_catalog.json from the ML service}';
    protected $description = 'Register only source-trained model artifacts and chronological holdout metrics.';

    public function handle(): int
    {
        $path = realpath($this->argument('catalog'));
        if (! $path || ! is_readable($path)) { $this->error('Catalog cannot be read.'); return self::FAILURE; }
        $catalog = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $models = $catalog['models'] ?? [];
        $hasDaily2027Model = collect($models)->contains(fn ($model) => ($model['model_type'] ?? null) === 'daily_2027_climatology');
        foreach ($models as $model) {
            $isClimatology = ($model['model_type'] ?? null) === 'daily_2027_climatology';
            ModelVersion::updateOrCreate(['version' => $model['version']], [
                'name' => $model['name'] ?? ($isClimatology ? '2027 daily climate heat-risk model' : 'Retired 2025 historical pilot model'), 'algorithm' => $model['algorithm'], 'target_definition' => $model['target_definition'],
                'prediction_horizon_days' => (int) ($model['prediction_horizon_days'] ?? 1), 'metrics' => $model['metrics'], 'artifact_reference' => $model['artifact'],
                'training_dataset_reference' => $model['training_dataset_reference'] ?? 'All_8_Locations_Weather_Data.xlsx (2025 temperature-only pilot)', 'trained_at' => $model['trained_at'], 'status' => 'validated', 'limitations' => $model['limitations'],
            ]);
        }
        if ($hasDaily2027Model) {
            ModelVersion::where('version', 'heatwave-pilot-2025-v1')->update(['status' => 'retired']);
        }
        $this->info('Model catalog synchronised.'); return self::SUCCESS;
    }
}
