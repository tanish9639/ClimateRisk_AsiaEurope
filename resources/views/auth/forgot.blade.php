@extends('layouts.auth')
@section('content')
<div class="auth-copy"><span class="kicker">PASSWORD RESET</span><h1>Recover your account</h1><p>We will send a reset link if the address belongs to an account.</p></div><form class="auth-form" method="post" action="{{ route('password.email') }}">@csrf<label>Email<input type="email" name="email" autocomplete="email" required autofocus></label><button class="btn primary" type="submit">Send reset link <span>→</span></button></form><p class="auth-switch"><a href="{{ route('login') }}">← Back to sign in</a></p>
@endsection
