<?php

namespace App\Http\Controllers;

use App\Models\ClimateObservation;
use App\Models\Prediction;
use App\Models\Report;
use App\Models\Region;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(): View { return view('module', ['page' => 'reports', 'regions' => Region::with('country')->orderBy('name')->get(), 'reports' => Report::where('user_id', request()->user()->id)->latest()->paginate(12)]); }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['region_id' => ['nullable','exists:regions,id'], 'format' => ['required','in:pdf,csv']]);
        $region = isset($data['region_id']) ? Region::with(['country','observations.dataset','predictions.modelVersion'])->findOrFail($data['region_id']) : null;
        $report = Report::create(['user_id' => $request->user()->id, 'region_id' => $region?->id, 'filters' => ['focus' => '2027_daily_climatology_heat_risk'], 'format' => $data['format'], 'status' => 'queued']);
        try {
            if ($data['format'] === 'csv') {
                $file = $this->writeCsv($report, $region);
            } else {
                if (! class_exists(\Dompdf\Dompdf::class)) {
                    $report->update(['status' => 'failed']);
                    return redirect()->route('reports')->withErrors(['report' => 'Install PHP dependencies with composer install to enable PDF generation.']);
                }
                $reportData = $this->collectReportData($region);
                $pdf = new \Dompdf\Dompdf();
                $pdf->loadHtml(view('reports.pdf', compact('region', 'data', 'reportData'))->render());
                $pdf->setPaper('a4');
                $pdf->render();
                $file = "reports/{$report->id}-climate-report.pdf";
                Storage::disk(config('climate.report_disk'))->put($file, $pdf->output());
            }
            $report->update(['file_path' => $file, 'status' => 'ready', 'generated_at' => now()]);
        } catch (\Throwable $exception) {
            report($exception);
            $report->update(['status' => 'failed']);
            return redirect()->route('reports')->withErrors(['report' => 'The export could not be generated. No partial download was published.']);
        }
        return redirect()->route('reports')->with('success', 'Your '.$data['format'].' export is ready for download.');
    }

    private function writeCsv(Report $report, ?Region $region): string
    {
        $file = "reports/{$report->id}-climate-data.csv";
        $output = fopen('php://temp', 'r+');
        $safeCell = static function (mixed $value): string {
            $value = $value === null ? '' : (string) $value;
            return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
        };
        fputcsv($output, ['city','country','date','maximum_temperature_c','mean_temperature_c','minimum_temperature_c','hot_day','quality_flag','dataset','source','license','dataset_version','units','spatial_resolution','temporal_resolution']);
        ClimateObservation::with(['region.country','dataset'])
            ->when($region, fn ($query) => $query->where('region_id', $region->id))
            ->orderBy('observed_on')
            ->each(function (ClimateObservation $row) use ($output, $safeCell): void {
                $dataset = $row->dataset;
                fputcsv($output, array_map($safeCell, [
                    $row->region->name, $row->region->country->name, $row->observed_on->toDateString(),
                    $row->maximum_temperature_c, $row->mean_temperature_c, $row->minimum_temperature_c, $row->hot_day,
                    $row->quality_flag, $dataset->name, $dataset->source,
                    $dataset->license, $dataset->version, $dataset->units, $dataset->spatial_resolution, $dataset->temporal_resolution,
                ]));
            });
        rewind($output);
        Storage::disk(config('climate.report_disk'))->put($file, stream_get_contents($output));
        fclose($output);
        return $file;
    }

    private function collectReportData(?Region $region): array
    {
        $scope = static fn ($query) => $region ? $query->where('region_id', $region->id) : $query;
        $era5Dataset = \App\Models\Dataset::where('name', '2000–2025 eight-city ERA5-Land daily temperatures')->where('status', 'ready')->value('id');
        $observations = $scope(ClimateObservation::with(['region.country', 'dataset'])->when($era5Dataset, fn ($query) => $query->where('dataset_id', $era5Dataset))->orderByDesc('observed_on'))->take(24)->get()->sortBy('observed_on')->values();
        $predictions = $scope(Prediction::where('target', '2027_daily_climatology_heat_risk')->with(['region.country', 'modelVersion'])->orderByDesc('probability'))->take(12)->get();
        $datasets = $observations->pluck('dataset')->filter()->unique('id')->values();
        $temperatures = $observations->filter(fn (ClimateObservation $observation) => $observation->mean_temperature_c !== null)->values();
        $min = $temperatures->min('mean_temperature_c');
        $max = $temperatures->max('mean_temperature_c');
        $range = max(1, (float) $max - (float) $min);
        $temperatureTrend = $temperatures->take(-12)->map(fn (ClimateObservation $observation) => [
            'label' => $observation->observed_on->format('d M'),
            'value' => (float) $observation->mean_temperature_c,
            'height' => max(8, (int) round((((float) $observation->mean_temperature_c - (float) $min) / $range) * 86 + 8)),
        ])->values();

        return compact('observations', 'predictions', 'datasets', 'temperatureTrend');
    }

    public function download(Report $report)
    {
        abort_unless($report->user_id === request()->user()->id || request()->user()->role === 'admin', 403);
        abort_unless($report->status === 'ready' && $report->file_path && Storage::disk(config('climate.report_disk'))->exists($report->file_path), 404);
        return Storage::disk(config('climate.report_disk'))->download($report->file_path);
    }
}
