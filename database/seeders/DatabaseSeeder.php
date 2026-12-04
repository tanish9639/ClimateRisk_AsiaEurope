<?php

namespace Database\Seeders;

use App\Models\Country;
use App\Models\Dataset;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(['email' => 'admin@climaterisk.local'], ['name' => 'ClimateRisk Administrator', 'password' => 'ChangeMe!12345', 'role' => 'admin']);
        foreach ([
            ['Beijing','China','CHN','Asia',39.894550,116.359830], ['Stuttgart','Germany','DEU','Europe',48.681896,9.121621],
            ['Budapest','Hungary','HUN','Europe',47.486816,19.064040], ['Delhi','India','IND','Asia',28.646748,77.274800],
            ['Rome','Italy','ITA','Europe',41.862915,12.539912], ['Tokyo','Japan','JPN','Asia',35.676624,139.691120],
            ['Warsaw','Poland','POL','Europe',52.267130,20.961182], ['Riyadh','Saudi Arabia','SAU','Asia',24.710016,46.688103],
        ] as [$city,$name,$iso,$continent,$lat,$lng]) {
            $country = Country::updateOrCreate(['iso_code' => $iso], ['name' => $name,'continent' => $continent,'latitude' => $lat,'longitude' => $lng,'data_status' => 'unavailable']);
            Region::updateOrCreate(['country_id' => $country->id,'name' => $city], ['latitude' => $lat,'longitude' => $lng,'boundary_reference' => 'User-supplied workbook grid point; country reference from Natural Earth','data_status' => 'unavailable']);
        }
        Dataset::updateOrCreate(['name' => '2025 eight-city hourly temperature pilot'], ['source' => 'User-supplied workbook; accompanying analysis identifies Open-Meteo hourly temperature data','license' => 'Not supplied; verify before redistribution','version' => '2025 pilot','variables' => ['temperature_2m_c'],'units' => 'degrees C','spatial_resolution' => 'Eight named city grid points','temporal_resolution' => 'Hourly aggregated to daily','file_reference' => 'data/raw/All_8_Locations_Weather_Data.xlsx','preprocessing_notes' => 'Daily maximum, mean, and minimum temperature are derived without imputation. >=30 degC is used as the study heatwave-risk proxy.','missing_value_policy' => 'Retain missing values and exclude incomplete feature rows from training.','status' => 'registered']);
    }
}
