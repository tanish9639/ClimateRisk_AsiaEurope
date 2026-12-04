<?php

namespace App\Jobs;

use App\Models\ClimateObservation;
use App\Models\Country;
use App\Models\Dataset;
use App\Models\Region;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ProcessClimateDataset implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $timeout = 900;
    public function __construct(public string $path, public int $datasetId) {}
    public function handle(): void { self::import($this->path, Dataset::findOrFail($this->datasetId)); }

    public static function import(string $path, Dataset $dataset): array
    {
        $dataset->update(['status' => 'processing']);
        $handle = null;
        try {
            $handle = fopen($path, 'r');
            if (! $handle) throw new \InvalidArgumentException('The supplied CSV cannot be opened.');
            $headers = fgetcsv($handle);
            $headers = $headers ? array_map(static fn (string $header): string => trim(str_replace("\xEF\xBB\xBF", '', $header)), $headers) : null;
            $required = ['iso_code','observed_on'];
            if (! $headers || array_diff($required, $headers) || count($headers) !== count(array_unique($headers))) {
                throw new \InvalidArgumentException('CSV must include unique iso_code and observed_on headers.');
            }
            $imported = $skipped = 0;
            $countries = Country::all()->keyBy('iso_code');
            $regionCache = [];
            $batch = [];
            $touchedCountries = [];
            $flush = static function () use (&$batch): void {
                if ($batch) {
                    DB::table('climate_observations')->upsert(
                        $batch,
                        ['region_id','dataset_id','observed_on','period_type'],
                        ['mean_temperature_c','maximum_temperature_c','minimum_temperature_c','hot_day','quality_flag','updated_at'],
                    );
                    $batch = [];
                }
            };
            $valueFields = ['mean_temperature_c','maximum_temperature_c','minimum_temperature_c','hot_day'];
            while (($line = fgetcsv($handle)) !== false) {
                if (count($line) !== count($headers)) { $skipped++; continue; }
                $row = array_combine($headers, $line);
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($row['observed_on']));
                $dateErrors = \DateTimeImmutable::getLastErrors();
                if (! $date || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))) { $skipped++; continue; }
                $countryCode = strtoupper(trim($row['iso_code']));
                $country = $countries->get($countryCode);
                $periodType = trim($row['period_type'] ?? '') ?: 'daily';
                $regionName = trim($row['region_name'] ?? '');
                if (! $country || !in_array($periodType, ['daily','monthly','seasonal','annual'], true) || mb_strlen($regionName) > 180) { $skipped++; continue; }
                $attributes = ['observed_on'=>$date->format('Y-m-d'),'period_type'=>$periodType];
                $invalid = false;
                foreach ($valueFields as $field) {
                    $value = trim($row[$field] ?? '');
                    if ($value === '') { $attributes[$field] = null; continue; }
                    if (!is_numeric($value) || (float) $value != (float) $value) { $invalid = true; break; }
                    if ($field === 'hot_day' && !in_array((int) $value, [0, 1], true)) { $invalid = true; break; }
                    $attributes[$field] = $field === 'hot_day' ? (int) $value : (float) $value;
                }
                if ($invalid) { $skipped++; continue; }
                $regionName = $regionName ?: $country->name.' national aggregate';
                $regionKey = $country->id.':'.$regionName;
                if (! array_key_exists($regionKey, $regionCache)) {
                    $regionCache[$regionKey] = Region::firstOrCreate(['country_id' => $country->id, 'name' => $regionName], ['latitude' => $country->latitude, 'longitude' => $country->longitude, 'data_status' => 'available']);
                }
                $region = $regionCache[$regionKey];
                $attributes += ['region_id'=>$region->id,'dataset_id'=>$dataset->id];
                $quality = trim($row['quality_flag'] ?? 'verified') ?: 'verified';
                $attributes['quality_flag'] = in_array($quality, ['verified','estimated','missing'], true) ? $quality : 'missing';
                $attributes['created_at'] = now();
                $attributes['updated_at'] = now();
                $batch[] = $attributes;
                $touchedCountries[$country->id] = $country;
                if (count($batch) >= 80) $flush();
                $imported++;
            }
            $flush();
            if ($imported === 0) throw new \InvalidArgumentException('No valid climate observation rows were found in the CSV.');
            foreach ($touchedCountries as $country) $country->update(['data_status' => 'available']);
            foreach ($regionCache as $region) $region->update(['data_status' => 'available']);
            $dataset->update(['status' => 'ready']);
            return compact('imported','skipped');
        } catch (\Throwable $exception) {
            $dataset->update(['status' => 'failed']);
            throw $exception;
        } finally {
            if (is_resource($handle)) fclose($handle);
        }
    }
}
