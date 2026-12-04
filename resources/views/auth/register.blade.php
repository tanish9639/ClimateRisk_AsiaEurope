@extends('layouts.auth')
@section('content')
<div class="auth-copy"><span class="kicker">CREATE ACCOUNT</span><h1>Start a research workspace</h1><p>Standard users can explore published data and export their analysis.</p></div>
<form class="auth-form" method="post" action="{{ route('register') }}">@csrf<label>Your name<input name="name" value="{{ old('name') }}" autocomplete="name" required></label><label>Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label><label>Password <small>At least 12 characters</small><input type="password" name="password" autocomplete="new-password" required></label><label>Confirm password<input type="password" name="password_confirmation" autocomplete="new-password" required></label><button class="btn primary" type="submit">Create account <span>→</span></button></form><p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
@endsection
