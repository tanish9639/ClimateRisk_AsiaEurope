<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View { return view('auth.login'); }
    public function showRegister(): View { return view('auth.register'); }
    public function showReset(Request $request, string $token): View { return view('auth.reset', ['token' => $token, 'email' => $request->query('email')]); }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required','string','max:120'], 'email' => ['required','email','max:255','unique:users'], 'password' => ['required','confirmed','min:12']]);
        $user = User::create($data);
        Auth::login($user);
        AuditLog::create(['user_id' => $user->id, 'action' => 'account.registered', 'ip_address' => $request->ip()]);
        return redirect()->route('dashboard')->with('success', 'Your account is ready.');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required','email'], 'password' => ['required','string']]);
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'The supplied credentials do not match our records.'])->onlyInput('email');
        }
        $request->session()->regenerate();
        AuditLog::create(['user_id' => $request->user()->id, 'action' => 'account.logged_in', 'ip_address' => $request->ip()]);
        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        AuditLog::create(['user_id' => $request->user()?->id, 'action' => 'account.logged_out', 'ip_address' => $request->ip()]);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login')->with('success', 'You have been signed out.');
    }

    public function forgot(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required','email']]);
        // Laravel's broker avoids disclosing whether an account exists. Configure mail in .env for delivery.
        Password::sendResetLink($request->only('email'));
        return back()->with('success', 'If that address is registered, a reset link has been queued.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate(['token'=>['required'],'email'=>['required','email'],'password'=>['required','confirmed','min:12']]);
        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
            AuditLog::create(['user_id' => $user->id, 'action' => 'account.password_reset']);
        });
        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('success', 'Password updated. You can now sign in.')
            : back()->withErrors(['email' => __($status)]);
    }
}
