<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Sign-in against the existing `user` table, keeping its lockout rules (failed_attempts, locked_until). */
class LoginController extends Controller
{
    public function create()
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request)
    {
        $cred = $request->validate(['username' => ['required', 'string'], 'password' => ['required', 'string']]);
        $fail = fn (string $m) => throw ValidationException::withMessages(['username' => $m]);

        $user = User::where('username', $cred['username'])->first();
        if (! $user) {
            Audit::log('LOGIN_FAILED', 'auth', 'user', null, null, ['username' => $cred['username']]);
            $fail('Invalid username or password. Please try again.');
        }
        if (! $user->is_active) {
            $fail('This account is inactive. Contact your administrator.');
        }
        if ($user->locked_until && strtotime($user->locked_until) > time()) {
            $fail('Account is temporarily locked. Try again later.');
        }
        if (! Hash::check($cred['password'], $user->password_hash)) {
            $attempts = $user->failed_attempts + 1;
            $lock = null;
            if ($attempts >= 5) {
                $lock = now()->addMinutes(15);
                $attempts = 0;
            }
            User::whereKey($user->id)->update(['failed_attempts' => $attempts, 'locked_until' => $lock]);
            Audit::log('LOGIN_FAILED', 'auth', 'user', $user->id);
            $fail('Invalid username or password. Please try again.');
        }

        User::whereKey($user->id)->update(['failed_attempts' => 0, 'locked_until' => null, 'last_login_at' => now()]);
        Auth::login($user);
        $request->session()->regenerate();
        Audit::log('LOGIN', 'auth', 'user', $user->id);

        return redirect()->intended(route('correspondence.index'));
    }

    public function destroy(Request $request)
    {
        Audit::log('LOGOUT', 'auth', 'user', $request->user()->id);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
