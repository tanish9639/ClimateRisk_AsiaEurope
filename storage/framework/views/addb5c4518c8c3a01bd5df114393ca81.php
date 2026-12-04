<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
  @page { margin: 28px 32px; }
  body { color:#16242e; font-family:DejaVu Sans,sans-serif; font-size:10px; line-height:1.45; }
  h1 { font-size:24px; margin:2px 0 5px; } h2 { border-bottom:1px solid #cfd8d6; font-size:14px; margin:22px 0 8px; padding-bottom:4px; }
  .meta,.muted { color:#68777b; } .notice { background:#eef6f3; border-left:4px solid #187d72; margin:14px 0; padding:10px; }
  table { border-collapse:collapse; margin:7px 0; width:100%; } th,td { border-bottom:1px solid #dce4e1; padding:5px; text-align:left; vertical-align:top; } th { color:#52666a; font-size:8px; text-transform:uppercase; }
  .metric { background:#f3f7f6; display:inline-block; margin:0 1% 8px 0; padding:8px; width:30%; } .metric b { display:block; font-size:15px; margin-top:2px; }
  .chart { border-bottom:1px solid #b8c8c4; height:104px; margin:8px 0 2px; padding-left:5px; white-space:nowrap; } .bar { display:inline-block; height:100%; margin-right:4px; position:relative; vertical-align:bottom; width:15px; } .bar i { background:#187d72; bottom:0; display:block; position:absolute; width:100%; } .bar small { bottom:-17px; color:#68777b; font-size:6px; left:-2px; position:absolute; white-space:nowrap; }
  .page-break { page-break-before:always; }
</style>
</head>
<body>
  <p class="meta">CLIMATERISK GLOBAL · GENERATED <?php echo e(now()->format('d M Y H:i')); ?></p>
  <h1><?php echo e($region ? $region->name.' 2027 heat-risk estimates' : '2027 heat-risk estimate report'); ?></h1>
  <p class="meta"><?php echo e($region?->country?->name ?? 'All supported cities'); ?> · 2027 target dates · model trained on 2000–2025 ERA5-Land data</p>
  <div class="notice"><b>Climate estimate notice.</b> These are seasonal city/date estimates. They are not actual 2027 weather, live forecasts, or official emergency warnings.</div>

  <h2>Evidence overview</h2>
  <div class="metric"><span class="muted">Source observations</span><b><?php echo e($reportData['observations']->count()); ?></b><span>Latest retained records in this export</span></div>
  <div class="metric"><span class="muted">2027 estimates</span><b><?php echo e($reportData['predictions']->count()); ?></b><span>Highest-risk city/date estimates shown</span></div>
  <div class="metric"><span class="muted">Source datasets</span><b><?php echo e($reportData['datasets']->count()); ?></b><span>Attached provenance records</span></div>

  <h2>Historical indicator plot</h2>
  <?php if($reportData['temperatureTrend']->isNotEmpty()): ?>
    <p class="muted">Recent imported mean-temperature values (degC); each bar is a source observation and is not interpolated.</p>
    <div class="chart"><?php $__currentLoopData = $reportData['temperatureTrend']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $point): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><span class="bar" title="<?php echo e($point['label']); ?>: <?php echo e($point['value']); ?> degC"><i style="height:<?php echo e($point['height']); ?>px"></i><small><?php echo e($point['label']); ?></small></span><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></div>
  <?php else: ?>
    <p class="muted">No mean-temperature source observations are available in this export scope.</p>
  <?php endif; ?>

  <h2>Source metadata</h2>
  <table><thead><tr><th>Dataset</th><th>Source / licence</th><th>Units</th><th>Resolution</th><th>Coverage</th><th>Missing-data policy</th></tr></thead><tbody>
  <?php $__empty_1 = true; $__currentLoopData = $reportData['datasets']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dataset): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr><td><?php echo e($dataset->name); ?><br><span class="muted"><?php echo e($dataset->version); ?></span></td><td><?php echo e($dataset->source); ?><br><span class="muted"><?php echo e($dataset->license); ?></span></td><td><?php echo e($dataset->units); ?></td><td><?php echo e($dataset->spatial_resolution); ?> / <?php echo e($dataset->temporal_resolution); ?></td><td><?php echo e($dataset->coverage_start?->format('Y-m-d') ?? 'Not recorded'); ?> - <?php echo e($dataset->coverage_end?->format('Y-m-d') ?? 'Not recorded'); ?></td><td><?php echo e($dataset->missing_value_policy); ?></td></tr>
  <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="6" class="muted">No source dataset is attached to the records in this export scope.</td></tr><?php endif; ?>
  </tbody></table>

  <div class="page-break"></div>
  <h2>2027 daily climate estimates</h2>
  <table><thead><tr><th>Region</th><th>Target date</th><th>Est. mean high (°C)</th><th>Chance of ≥30°C</th><th>Risk</th><th>Model</th></tr></thead><tbody>
  <?php $__empty_1 = true; $__currentLoopData = $reportData['predictions']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $prediction): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?><tr><td><?php echo e($prediction->region->country->name); ?> - <?php echo e($prediction->region->name); ?></td><td><?php echo e($prediction->prediction_start->format('d M Y')); ?></td><td><?php echo e(number_format((float) data_get($prediction->input_summary, 'estimated_mean_daily_maximum_temperature_c'), 1)); ?></td><td><?php echo e($prediction->probability === null ? '—' : number_format($prediction->probability * 100, 1).'%'); ?></td><td><?php echo e(ucfirst($prediction->risk_category)); ?></td><td><?php echo e($prediction->modelVersion?->version ?? 'Not recorded'); ?></td></tr>
  <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?><tr><td colspan="6" class="muted">No 2027 daily estimates are available in this export scope.</td></tr><?php endif; ?>
  </tbody></table>

  <h2>Traceability and limitations</h2>
  <p class="muted">Historical training data: Open-Meteo Historical Weather API ERA5-Land reanalysis for 2000–2025 at eight city grid points, licensed CC BY 4.0. Reanalysis values are estimates rather than station-verified observations; incomplete days are omitted and not imputed. The model learns city-specific calendar-season patterns and estimates the historical chance of daily maximum temperature reaching 30°C. It does not forecast actual 2027 weather, apply a local percentile-based heatwave definition, or issue an official warning. Attribute Open-Meteo and the underlying ERA5-Land / ECMWF data.</p>
</body>
</html>
<?php /**PATH /Users/tanishkumar/Desktop/ClimateRisk-Global/backend/resources/views/reports/pdf.blade.php ENDPATH**/ ?>