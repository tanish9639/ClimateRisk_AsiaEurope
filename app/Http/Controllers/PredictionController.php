<?php

namespace App\Http\Controllers;

use App\Models\ModelVersion;
use App\Models\Prediction;
use App\Models\Region;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PredictionController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate([
            'region_id' => ['nullable','integer','exists:regions,id'],
            'prediction_date' => ['nullable','date_format:Y-m-d'],
        ]);
        $regions = Region::with('country')->orderBy('name')->get();
        $selectedRegionId = (int) ($data['region_id'] ?? $regions->first()?->id ?? 0);
        $selectedDate = $data['prediction_date'] ?? '2027-01-01';
        if (! str_starts_with($selectedDate, '2027-')) $selectedDate = '2027-01-01';
        $selectedPrediction = Prediction::where('target', '2027_daily_climatology_heat_risk')
            ->where('region_id', $selectedRegionId)
            ->whereDate('prediction_start', $selectedDate)
            ->with(['region.country','modelVersion'])
            ->first();

        return view('module', [
            'page' => 'predictions',
            'regions' => $regions,
            'models' => ModelVersion::where('version', 'heat-risk-2027-era5-land-v1')->get(),
            'predictions' => Prediction::where('target', '2027_daily_climatology_heat_risk')
                ->with(['region.country','modelVersion'])->orderByDesc('probability')->paginate(12),
            'selectedPrediction' => $selectedPrediction,
            'selectedRegionId' => $selectedRegionId,
            'selectedDate' => $selectedDate,
        ]);
    }
}
