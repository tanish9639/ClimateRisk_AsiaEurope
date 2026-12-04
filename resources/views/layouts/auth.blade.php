<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{{ $title ?? 'ClimateRisk Global' }}</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/climate-risk.css') }}">
</head>
<body class="auth-body">
  <main class="auth-card">
    <a class="brand dark" href="{{ route('login') }}"><span class="brand-mark">◒</span><span>ClimateRisk <b>Global</b></span></a>
    @if(session('success'))
      <div class="flash success">✓ {{ session('success') }}</div>
    @endif
    @if($errors->any())
      <div class="flash error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @yield('content')
  </main>
  <aside class="auth-aside"><div class="atmosphere"></div><div><span class="kicker light">SOURCE-AWARE CLIMATE INTELLIGENCE</span><h1>Clarity for a changing climate.</h1><p>Explore documented data, measured risk indicators, and clearly bounded climate projections for Europe and Asia.</p></div><small>Decision support only - never an emergency-warning service.</small></aside>
</body>
</html>
