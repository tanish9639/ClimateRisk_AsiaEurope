<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Models\ModelVersion;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_sign_in(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_a_user_can_view_the_dashboard_and_map_data(): void
    {
        $user = User::factory()->create();
        $country = Country::create(['name' => 'Germany', 'iso_code' => 'DEU', 'continent' => 'Europe', 'latitude' => 51.165691, 'longitude' => 10.451526]);
        Region::create(['country_id' => $country->id, 'name' => 'Germany national aggregate', 'latitude' => 51.165691, 'longitude' => 10.451526]);
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('2027 DAILY CLIMATE ESTIMATES');
        $this->actingAs($user)->getJson('/api/v1/regions')->assertOk()->assertJsonPath('type', 'FeatureCollection')->assertJsonCount(1, 'features');
    }

    public function test_standard_users_cannot_open_administration(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']))->get('/admin')->assertForbidden();
    }

    public function test_a_user_can_generate_a_traceable_pdf_report(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $this->actingAs($user)->post('/reports', ['format' => 'pdf'])
            ->assertRedirect('/reports');
        $this->assertDatabaseHas('reports', ['user_id' => $user->id, 'format' => 'pdf', 'status' => 'ready']);
        $report = \App\Models\Report::firstOrFail();
        Storage::disk('local')->assertExists($report->file_path);
    }

    public function test_an_administrator_can_register_source_metadata(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post('/admin/datasets', [
            'name' => 'ERA5 validation source',
            'source' => 'Open-Meteo hourly temperature data',
            'license' => 'Open data licence',
            'variables' => 'temperature_2m_c',
            'units' => 'degrees C',
            'spatial_resolution' => 'City grid point',
            'temporal_resolution' => 'hourly',
            'missing_value_policy' => 'Retain missing values without imputation.',
        ])->assertRedirect('/admin');

        $this->assertDatabaseHas('datasets', [
            'name' => 'ERA5 validation source',
            'status' => 'registered',
        ]);
    }

    public function test_a_user_can_view_a_city_date_estimate_selection(): void
    {
        $user = User::factory()->create();
        $country = Country::create(['name' => 'Germany', 'iso_code' => 'DEU', 'continent' => 'Europe']);
        $region = Region::create(['country_id' => $country->id, 'name' => 'Germany national aggregate', 'latitude' => 52.5]);
        ModelVersion::create([
            'name' => 'Heatwave classifier',
            'algorithm' => 'random_forest',
            'version' => 'test-v1',
            'target_definition' => 'Documented event definition',
            'prediction_horizon_days' => 7,
            'metrics' => ['f1' => .8],
            'status' => 'validated',
            'trained_at' => now(),
            'limitations' => 'Decision support only.',
        ]);

        $this->actingAs($user)->get('/predictions?region_id='.$region->id.'&prediction_date=2027-01-01')
            ->assertOk()
            ->assertSee('2027 heat-risk predictions')
            ->assertSee('Germany national aggregate');
    }
}
