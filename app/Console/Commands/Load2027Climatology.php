<?php

namespace App\Console\Commands;

use App\Jobs\ProcessClimateDataset;
use App\Models\Country;
use App\Models\Dataset;
use App\Models\ModelVersion;
use App\Models\Prediction;
use App\Models\Region;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class Load2027Climatology extends Command
{
    protected $signature = 'climate:load-2027-climatology {manifest : ERA5-Land source manifest JSON} {observations : Historical daily observation CSV} {forecast : Precomputed daily 2027 estimate CSV}';
    protected $description = 'Register multi-year ERA5-Land data and load the trained daily 2027 city estimates.';

    public function handle(): int
    {
        $manifestPath = realpath($this->argument('manifest'));
        $observationsPath = realpath($this->argument('observations'));
        $forecastPath = realpath($this->argument('forecast'));
        if (! $manifestPath || ! is_readable($manifestPath) || ! $observationsPath || ! is_readable($observationsPath) || ! $forecastPath || ! is_readable($forecastPath)) {
            $this->error('Manifest, observation CSV, and forecast CSV must all be readable files.');
            return self::FAILURE;
        }

        $manifest = json_decode(file_get_contents($manifestPath), true, flags: JSON_THROW_ON_ERROR);
        if (($manifest['source'] ?? null) !== 'Open-Meteo Historical Weather API, ERA5-Land reanalysis'
            || ($manifest['coverage'][0] ?? null) !== '2000-01-01'
            || ($manifest['coverage'][1] ?? null) !== '2025-12-31') {
            $this->error('The manifest must describe the documented 2000–2025 Open-Meteo ERA5-Land training data.');
            return self::FAILURE;
        }
        $forecastRows = $this->readForecast($forecastPath);
        if ($forecastRows === null) return self::FAILURE;

        $dataset = Dataset::updateOrCreate(['name' => '2000–2025 eight-city ERA5-Land daily temperatures'], [
            'source' => $manifest['source'].' (Open-Meteo)',
            'license' => 'CC BY 4.0; attribute Open-Meteo and the underlying ERA5-Land/ECMWF data',
            'version' => 'ERA5-Land 2000–2025',
            'variables' => ['temperature_2m_max','temperature_2m_min','temperature_2m_mean'],
            'units' => 'degrees Celsius',
            'spatial_resolution' => 'ERA5-Land approximately 0.1 degrees (about 11 km); eight city grid points',
            'temporal_resolution' => 'Daily, local calendar day',
            'retrieved_at' => $manifest['retrieved_at'] ?? now(),
            'coverage_start' => $manifest['coverage'][0],
            'coverage_end' => $manifest['coverage'][1],
            'file_reference' => $observationsPath,
            'preprocessing_notes' => 'ERA5-Land reanalysis is an estimated gridded product. Daily maximum, mean, and minimum are retained without imputation. A 30°C daily maximum is the project hot-day proxy.',
            'missing_value_policy' => $manifest['missing_value_policy'] ?? 'Incomplete days omitted; no temperature imputation.',
            'status' => 'registered',
        ]);

        try {
            $import = ProcessClimateDataset::import($observationsPath, $dataset);
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Historical observations could not be imported: '.$exception->getMessage());
            return self::FAILURE;
        }

        $version = 'heat-risk-2027-era5-land-v1';
        $model = ModelVersion::where('version', $version)->where('status', 'validated')->first();
        if (! $model) {
            $this->error('Register the trained model catalog first with climate:sync-models.');
            return self::FAILURE;
        }

        $limitations = $model->limitations;
        $saved = 0;
        DB::transaction(function () use ($forecastRows, $model, $limitations, &$saved): void {
            foreach ($forecastRows as $row) {
                $country = Country::where('iso_code', $row['iso_code'])->first();
                $region = $country ? Region::where('country_id', $country->id)->where('name', $row['region_name'])->first() : null;
                if (! $region) throw new \RuntimeException('Forecast CSV includes an unregistered city: '.$row['region_name']);

                $probability = (float) $row['probability_daily_maximum_at_least_30_c'];
                $estimatedMaximum = (float) $row['estimated_mean_maximum_temperature_c'];
                $summary = [
                    'input_source' => 'historical_reanalysis_climatology',
                    'historical_period' => '2000–2025',
                    'estimated_mean_daily_maximum_temperature_c' => $estimatedMaximum,
                    'daily_maximum_threshold_c' => 30,
                    'prediction_basis' => 'City-specific seasonal pattern fitted to multi-year historical daily temperatures; no 2027 observed weather inputs.',
                ];
                $response = [
                    'model_version' => $model->version,
                    'model_type' => 'daily_2027_climatology',
                    'target' => '2027_daily_climatology_heat_risk',
                    'probability' => $probability,
                    'risk_category' => $row['risk_category'],
                    'estimated_mean_daily_maximum_temperature_c' => $estimatedMaximum,
                    'input_summary' => $summary,
                    'limitations' => $limitations,
                ];
                Prediction::updateOrCreate([
                    'region_id' => $region->id,
                    'model_version_id' => $model->id,
                    'target' => '2027_daily_climatology_heat_risk',
                    'prediction_start' => $row['prediction_date'],
                ], [
                    'prediction_end' => $row['prediction_date'],
                    'probability' => $probability,
                    'risk_category' => $row['risk_category'],
                    'uncertainty' => $limitations,
                    'input_summary' => $summary,
                    'service_response' => $response,
                    'status' => 'completed',
                ]);
                $saved++;
            }
        });

        $this->info("Imported {$import['imported']} historical daily observations (skipped {$import['skipped']}); loaded {$saved} daily estimates for 2027.");
        return self::SUCCESS;
    }

    private function readForecast(string $path): ?array
    {
        $handle = fopen($path, 'r');
        $headers = $handle ? fgetcsv($handle) : false;
        $required = ['iso_code','region_name','prediction_date','estimated_mean_maximum_temperature_c','probability_daily_maximum_at_least_30_c','risk_category','model_version','input_source'];
        if (! $handle || ! $headers || array_diff($required, $headers)) {
            if (is_resource($handle)) fclose($handle);
            $this->error('Forecast CSV is missing required columns.');
            return null;
        }
        $rows = [];
        $keys = [];
        while (($values = fgetcsv($handle)) !== false) {
            if (count($values) !== count($headers)) continue;
            $row = array_combine($headers, $values);
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $row['prediction_date']);
            $dateErrors = \DateTimeImmutable::getLastErrors();
            $probability = $row['probability_daily_maximum_at_least_30_c'];
            $temperature = $row['estimated_mean_maximum_temperature_c'];
            if (! $date || $date->format('Y') !== '2027' || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))
                || ! is_numeric($probability) || (float) $probability < 0 || (float) $probability > 1
                || ! is_numeric($temperature) || ! in_array($row['risk_category'], ['low','moderate','high'], true)
                || $row['model_version'] !== 'heat-risk-2027-era5-land-v1' || $row['input_source'] !== 'historical_reanalysis_climatology') {
                fclose($handle);
                $this->error('Forecast CSV contains an invalid 2027 model row.');
                return null;
            }
            $key = $row['iso_code'].'|'.$row['region_name'].'|'.$row['prediction_date'];
            if (isset($keys[$key])) {
                fclose($handle);
                $this->error('Forecast CSV contains duplicate city/date rows.');
                return null;
            }
            $keys[$key] = true;
            $rows[] = $row;
        }
        fclose($handle);
        if (count($rows) !== 8 * 365) {
            $this->error('Forecast CSV must contain exactly 365 daily estimates for each of the eight registered cities.');
            return null;
        }
        return $rows;
    }
}
