<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}"><meta name="description" content="ClimateRisk Global 2027 daily climate-based temperature estimates.">
  <title>{{ $title ?? 'ClimateRisk Global' }}</title>
  <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Mono&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  @if(($page ?? '') === 'map')<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">@endif
  <link rel="stylesheet" href="{{ asset('css/climate-risk.css') }}">
</head>
<body data-page="{{ $page ?? 'dashboard' }}">
  <div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="Primary navigation">
      <a class="brand" href="{{ route('dashboard') }}"><span class="brand-mark">◒</span><span>ClimateRisk <b>Global</b></span></a>
      <div class="workspace"><span class="pulse"></span><div><small>RESEARCH WORKSPACE</small><strong>Europe + Asia</strong></div></div>
      <p class="nav-title">EXPLORE</p>
      <nav>
        <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><i>⌂</i>Overview</a>
        <a class="{{ request()->routeIs('map') ? 'active' : '' }}" href="{{ route('map') }}"><i>◉</i>2027 risk map</a>
        <a class="{{ request()->routeIs('analysis') ? 'active' : '' }}" href="{{ route('analysis') }}"><i>⌁</i>Historical data</a>
        <a class="{{ request()->routeIs('predictions*') ? 'active' : '' }}" href="{{ route('predictions') }}"><i>✦</i>2027 Prediction Centre</a>
      </nav>
      <p class="nav-title nav-space">REPORT</p>
      <nav><a class="{{ request()->routeIs('reports*') ? 'active' : '' }}" href="{{ route('reports') }}"><i>⇩</i>2027 reports & exports</a></nav>
      @if(auth()->user()->role === 'admin')<p class="nav-title nav-space">ADMINISTRATION</p><nav><a class="{{ request()->routeIs('admin') ? 'active' : '' }}" href="{{ route('admin') }}"><i>⚙</i>Data & models</a><a class="{{ request()->routeIs('admin.password.*') ? 'active' : '' }}" href="{{ route('admin.password.edit') }}"><i>♙</i>Change password</a></nav>@endif
      <div class="sidebar-foot"><div class="disclaimer"><b>Decision support only</b><span>Not an emergency-warning service.</span></div><div class="profile"><span class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span><div><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->role) }}</small></div><form method="post" action="{{ route('logout') }}">@csrf<button title="Sign out" aria-label="Sign out">↪</button></form></div></div>
    </aside>
    <main class="main">
      <header class="topbar"><button class="menu-button" id="menuButton" aria-label="Open menu">☰</button><div class="breadcrumb"><span>ClimateRisk Global</span><b>/</b><strong>{{ $heading ?? 'Overview' }}</strong></div><div class="top-status"><span class="status-dot"></span>2027 climate estimates</div></header>
      <div class="content">
        @if(session('success'))<div class="flash success" role="status">✓ {{ session('success') }}</div>@endif
        @if($errors->any())<div class="flash error" role="alert"><b>Please review the following:</b><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @yield('content')
      </div>
    </main>
  </div>
  <script>window.ClimateRisk={regionsUrl:"{{ url('/api/v1/regions') }}",seriesUrl:"{{ url('/api/v1/observations/series') }}",boundariesUrl:"{{ asset('data/natural-earth-110m-countries.geojson') }}"};</script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
  @if(($page ?? '') === 'map')<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>@endif
  <script src="{{ asset('js/climate-risk.js') }}" defer></script>
</body>
</html>
