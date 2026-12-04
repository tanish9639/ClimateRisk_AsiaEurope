@extends('layouts.auth')
@section('content')
<div class="auth-copy"><span class="kicker">PASSWORD RESET</span><h1>Choose a new password</h1><p>Use a long, unique password for your ClimateRisk account.</p></div>
<form class="auth-form" method="post" action="{{ route('password.update') }}">@csrf<input type="hidden" name="token" value="{{ $token }}"><label>Email<input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required autofocus></label><label>New password <small>At least 12 characters</small><input type="password" name="password" autocomplete="new-password" required></label><label>Confirm new password<input type="password" name="password_confirmation" autocomplete="new-password" required></label><button class="btn primary" type="submit">Update password <span>→</span></button></form>
@endsection
