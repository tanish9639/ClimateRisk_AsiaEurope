<?php

namespace Tests\Feature;

use App\Jobs\ProcessClimateDataset;
use App\Models\ClimateObservation;
use App\Models\Country;
use App\Models\Dataset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ClimateDataImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_source_csv_imports_only_validated_observations(): void
    {
        $country = Country::create(['name' => 'Germany', 'iso_code' => 'DEU', 'continent' => 'Europe', 'latitude' => 51.1, 'longitude' => 10.4]);
        $dataset = Dataset::create(['name' => 'Authenticated ERA5 extract', 'source' => 'Copernicus ERA5', 'missing_value_policy' => 'Retain missing values.']);
        $path = $this->writeCsv(implode("\n", [
            'iso_code,observed_on,mean_temperature_c,maximum_temperature_c,minimum_temperature_c,hot_day,quality_flag',
            'DEU,2026-08-03,25.4,31.2,19.6,1,verified',
            'DEU,not-a-date,24.9,31.2,19.6,1,verified',
            'DEU,2026-08-04,twenty,31.2,19.6,1,verified',
        ]));

        try {
            $result = ProcessClimateDataset::import($path, $dataset);
        } finally {
            unlink($path);
        }

        $this->assertSame(1, $result['imported']);
        $this->assertSame(2, $result['skipped']);
        $this->assertDatabaseHas('climate_observations', ['dataset_id' => $dataset->id, 'mean_temperature_c' => 25.4]);
        $this->assertDatabaseCount('climate_observations', 1);
        $this->assertSame('ready', $dataset->refresh()->status);
        $this->assertSame('available', $country->refresh()->data_status);
    }

    public function test_import_fails_when_no_valid_observation_is_available(): void
    {
        Country::create(['name' => 'Germany', 'iso_code' => 'DEU', 'continent' => 'Europe']);
        $dataset = Dataset::create(['name' => 'Invalid source extract', 'source' => 'Copernicus ERA5', 'missing_value_policy' => 'Retain missing values.']);
        $path = $this->writeCsv("iso_code,observed_on\nDEU,invalid-date\n");

        try {
            ProcessClimateDataset::import($path, $dataset);
            $this->fail('An empty import must not be marked ready.');
        } catch (InvalidArgumentException) {
            $this->assertSame('failed', $dataset->refresh()->status);
        } finally {
            unlink($path);
        }
    }

    private function writeCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'climaterisk-test-');
        file_put_contents($path, $contents);
        return $path;
    }
}
