<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title><?php echo e($title ?? 'ClimateRisk Global'); ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?php echo e(asset('css/climate-risk.css')); ?>">
</head>
<body class="auth-body">
  <main class="auth-card">
    <a class="brand dark" href="<?php echo e(route('login')); ?>"><span class="brand-mark">◒</span><span>ClimateRisk <b>Global</b></span></a>
    <?php if(session('success')): ?>
      <div class="flash success">✓ <?php echo e(session('success')); ?></div>
    <?php endif; ?>
    <?php if($errors->any()): ?>
      <div class="flash error"><ul><?php $__currentLoopData = $errors->all(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $error): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><li><?php echo e($error); ?></li><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></ul></div>
    <?php endif; ?>
    <?php echo $__env->yieldContent('content'); ?>
  </main>
  <aside class="auth-aside"><div class="atmosphere"></div><div><span class="kicker light">SOURCE-AWARE CLIMATE INTELLIGENCE</span><h1>Clarity for a changing climate.</h1><p>Explore documented data, measured risk indicators, and clearly bounded climate projections for Europe and Asia.</p></div><small>Decision support only - never an emergency-warning service.</small></aside>
</body>
</html>
<?php /**PATH /Users/tanishkumar/Desktop/ClimateRisk-Global/backend/resources/views/layouts/auth.blade.php ENDPATH**/ ?>