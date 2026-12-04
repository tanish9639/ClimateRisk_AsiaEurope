<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>"><meta name="description" content="ClimateRisk Global 2027 daily climate-based temperature estimates.">
  <title><?php echo e($title ?? 'ClimateRisk Global'); ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <?php if(($page ?? '') === 'map'): ?><link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"><?php endif; ?>
  <link rel="stylesheet" href="<?php echo e(asset('css/climate-risk.css')); ?>">
</head>
<body data-page="<?php echo e($page ?? 'dashboard'); ?>">
  <div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Primary navigation">
      <a class="brand" href="<?php echo e(route('dashboard')); ?>"><span class="brand-mark">◒</span><span>ClimateRisk <b>Global</b></span></a>
      <div class="workspace"><span class="pulse"></span><div><small>RESEARCH WORKSPACE</small><strong>Europe + Asia</strong></div></div>
      <p class="nav-title">EXPLORE</p>
      <nav>
        <a class="<?php echo e(request()->routeIs('dashboard') ? 'active' : ''); ?>" href="<?php echo e(route('dashboard')); ?>"><i>⌂</i>Overview</a>
        <a class="<?php echo e(request()->routeIs('map') ? 'active' : ''); ?>" href="<?php echo e(route('map')); ?>"><i>◉</i>2027 risk map</a>
        <a class="<?php echo e(request()->routeIs('analysis') ? 'active' : ''); ?>" href="<?php echo e(route('analysis')); ?>"><i>⌁</i>Historical data</a>
        <a class="<?php echo e(request()->routeIs('predictions*') ? 'active' : ''); ?>" href="<?php echo e(route('predictions')); ?>"><i>✦</i>2027 Prediction Centre</a>
      </nav>
      <p class="nav-title nav-space">REPORT</p>
      <nav><a class="<?php echo e(request()->routeIs('reports*') ? 'active' : ''); ?>" href="<?php echo e(route('reports')); ?>"><i>⇩</i>2027 reports & exports</a></nav>
      <?php if(auth()->user()->role === 'admin'): ?><p class="nav-title nav-space">ADMINISTRATION</p><nav><a class="<?php echo e(request()->routeIs('admin') ? 'active' : ''); ?>" href="<?php echo e(route('admin')); ?>"><i>⚙</i>Data & models</a><a class="<?php echo e(request()->routeIs('admin.password.*') ? 'active' : ''); ?>" href="<?php echo e(route('admin.password.edit')); ?>"><i>♙</i>Change password</a></nav><?php endif; ?>
      <div class="sidebar-foot"><div class="disclaimer"><b>Decision support only</b><span>Not an emergency-warning service.</span></div><div class="profile"><span class="avatar"><?php echo e(strtoupper(substr(auth()->user()->name, 0, 1))); ?></span><div><strong><?php echo e(auth()->user()->name); ?></strong><small><?php echo e(ucfirst(auth()->user()->role)); ?></small></div><form method="post" action="<?php echo e(route('logout')); ?>"><?php echo csrf_field(); ?><button title="Sign out" aria-label="Sign out">↪</button></form></div></div>
    </aside>
    <main class="main">
      <header class="topbar"><button class="menu-button" id="menuButton" aria-label="Open menu">☰</button><div class="breadcrumb"><span>ClimateRisk Global</span><b>/</b><strong><?php echo e($heading ?? 'Overview'); ?></strong></div><div class="top-status"><span class="status-dot"></span>2027 climate estimates</div></header>
      <div class="content">
        <?php if(session('success')): ?><div class="flash success" role="status">✓ <?php echo e(session('success')); ?></div><?php endif; ?>
        <?php if($errors->any()): ?><div class="flash error" role="alert"><b>Please review the following:</b><ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div><?php endif; ?>
        <?php echo $__env->yieldContent('content'); ?>
      </div>
    </main>
  </div>
  <script>window.ClimateRisk={regionsUrl:"<?php echo e(url('/api/v1/regions')); ?>",seriesUrl:"<?php echo e(url('/api/v1/observations/series')); ?>",boundariesUrl:"<?php echo e(asset('data/natural-earth-110m-countries.geojson')); ?>"};</script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
  <?php if(($page ?? '') === 'map'): ?><script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script><?php endif; ?>
  <script src="<?php echo e(asset('js/climate-risk.js')); ?>" defer></script>
</body>
</html>
<?php /**PATH /Users/tanishkumar/Desktop/ClimateRisk-Global/backend/resources/views/layouts/app.blade.php ENDPATH**/ ?>