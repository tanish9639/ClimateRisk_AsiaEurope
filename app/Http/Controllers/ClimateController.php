<?php

namespace App\Http\Controllers;

use App\Models\ClimateObservation;
use App\Models\Country;
use App\Models\Dataset;
use App\Models\ModelVersion;
use App\Models\Prediction;
use App\Models\Region;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClimateController extends Controller
{
    public function dashboard(): View
    {
        return view('dashboard', [
            'countryCount' => Country::count(),
            'regionCount' => Region::count(),
            'observationCount' => ClimateObservation::count(),
            'forecastCount' => Prediction::where('target', '2027_daily_climatology_heat_risk')->count(),
            'datasetCount' => Dataset::where('status', 'ready')->count(),
            'recentPredictions' => Prediction::where('target', '2027_daily_climatology_heat_risk')->with(['region.country','modelVersion'])->orderByDesc('probability')->take(5)->get(),
            'model' => ModelVersion::where('status', 'validated')->latest('trained_at')->first(),
            'datasets' => Dataset::latest()->take(4)->get(),
        ]);
    }

    public function map(): View { return view('module', ['page' => 'map', 'countries' => Country::with('regions')->orderBy('name')->get()]); }
    public function analysis(): View
    {
        $era5Dataset = Dataset::where('name', '2000–2025 eight-city ERA5-Land daily temperatures')->where('status', 'ready')->value('id');
        return view('module', [
            'page' => 'analysis',
            'countries' => Country::with('regions')->orderBy('name')->get(),
            'observations' => ClimateObservation::with('region.country')
                ->when($era5Dataset, fn ($query) => $query->where('dataset_id', $era5Dataset))
                ->latest('observed_on')->take(50)->get(),
        ]);
    }
    public function admin(): View { return view('admin', ['datasets' => Dataset::latest()->get(), 'models' => ModelVersion::latest()->get(), 'users' => \App\Models\User::latest()->paginate(12)]); }

    public function regions(Request $request): JsonResponse
    {
        $filters = $request->validate(['date' => ['nullable','date_format:Y-m-d']]);
        $predictionDate = $filters['date'] ?? '2027-01-01';
        if (! str_starts_with($predictionDate, '2027-')) return response()->json(['message' => 'Map dates must be in 2027.'], 422);
        $query = Region::with(['country', 'predictions' => fn ($q) => $q->where('target', '2027_daily_climatology_heat_risk')->whereDate('prediction_start', $predictionDate)->with('modelVersion')]);
        if ($request->filled('continent')) { $query->whereHas('country', fn ($q) => $q->where('continent', $request->string('continent'))); }
        if ($request->filled('country')) { $query->whereHas('country', fn ($q) => $q->where('iso_code', $request->string('country'))); }
        $features = $query->get()->filter(fn (Region $r) => $r->latitude && $r->longitude)->map(function (Region $region) {
            $prediction = $region->predictions->first();
            return ['type' => 'Feature', 'geometry' => ['type' => 'Point', 'coordinates' => [(float) $region->longitude, (float) $region->latitude]], 'properties' => [
                'id' => $region->id, 'name' => $region->name, 'country' => $region->country->name, 'iso' => $region->country->iso_code,
                'status' => $region->data_status, 'probability' => $prediction?->probability, 'category' => $prediction?->risk_category ?? 'insufficient_data',
                'prediction_date' => $prediction?->prediction_start?->toDateString(), 'model_version' => $prediction?->modelVersion?->version,
                'input_source' => data_get($prediction?->input_summary, 'input_source'),
                'estimated_maximum_temperature_c' => data_get($prediction?->input_summary, 'estimated_mean_daily_maximum_temperature_c'),
            ]];
        })->values();
        return response()->json(['type' => 'FeatureCollection', 'features' => $features, 'prediction_date' => $predictionDate, 'source' => '2027 city-seasonal estimates trained from Open-Meteo ERA5-Land reanalysis']);
    }

    public function observationSeries(Request $request): JsonResponse
    {
        $data = $request->validate(['region_id' => ['required','exists:regions,id'], 'metric' => ['required','in:mean_temperature_c,maximum_temperature_c,minimum_temperature_c,hot_day']]);
        $era5Dataset = Dataset::where('name', '2000–2025 eight-city ERA5-Land daily temperatures')->where('status', 'ready')->value('id');
        $rows = ClimateObservation::where('region_id', $data['region_id'])
            ->when($era5Dataset, fn ($query) => $query->where('dataset_id', $era5Dataset))
            ->orderBy('observed_on')->get(['observed_on', $data['metric']]);
        return response()->json(['labels' => $rows->pluck('observed_on')->map->toDateString(), 'values' => $rows->pluck($data['metric']), 'count' => $rows->count()]);
    }
}
