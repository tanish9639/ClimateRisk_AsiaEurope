@extends('layouts.auth')
@section('content')
<div class="auth-copy"><span class="kicker">WELCOME BACK</span><h1>Sign in to your workspace</h1><p>Use the seeded administrator account or your registered account.</p></div>
<form class="auth-form" method="post" action="{{ route('login') }}">@csrf<label>Email<input type="email" name="email" value="{{ old('email', 'admin@climaterisk.local') }}" autocomplete="email" required autofocus></label><label>Password<input type="password" name="password" autocomplete="current-password" required></label><div class="form-row"><label class="check"><input type="checkbox" name="remember"> Remember me</label><a href="{{ route('password.request') }}">Forgot password?</a></div><button class="btn primary" type="submit">Sign in <span>→</span></button></form><p class="auth-switch">New to ClimateRisk? <a href="{{ route('register') }}">Create an account</a></p>
@endsection
