<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\PinGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

// AuthController - nag-handle sa login og logout operations
// owner: email + password, goes to the dashboard
// tindera: picks her name, types her 4 digit pin, goes to the POS

class AuthController extends Controller
{
    // Ipakita ang login page sa user
    public function showLogin(Request $request)
    {
        if ($request->user()) {
            return redirect()->route($request->user()->homeRoute());
        }

        return Inertia::render('Auth/Login', [
            // pins are hashed, so she picks her name first
            'staff' => User::with('store')
                ->where('role', 'tindera')
                ->where('is_active', true)
                ->whereNotNull('pin')
                ->orderBy('name')
                ->get()
                ->map(fn ($u) => [
                    'id'    => $u->id,
                    'name'  => $u->name,
                    'store' => $u->store?->name,
                    'emoji' => $u->store?->emoji ?? '👤',
                ]),
        ]);
    }

    // Owner login
    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // limit guesses per account, not per IP address (that can be faked)
        $key = 'owner-login:' . sha1(Str::lower($data['email']));
        if (RateLimiter::tooManyAttempts($key, 10)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            throw ValidationException::withMessages(['email' => "Too many tries. Wait {$minutes} min."]);
        }
        RateLimiter::hit($key, 10 * 60);

        // only active owners, a tindera has no password
        if (Auth::attempt([...$data, 'role' => 'owner', 'is_active' => true], $request->boolean('remember'))) {
            RateLimiter::clear($key);
            $request->session()->regenerate();
            return redirect()->intended(route('dashboard'));
        }

        throw ValidationException::withMessages(['email' => 'Wrong email or password.']);
    }

    // Tindera login
    public function loginPin(Request $request)
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'pin'     => ['required', 'digits:4'],
        ]);

        $user = User::where('role', 'tindera')->where('is_active', true)->find($data['user_id']);
        if (!$user) {
            throw ValidationException::withMessages(['pin' => 'This account is not active. Ask the owner.']);
        }
        PinGuard::check($user, $data['pin']);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('pos');
    }

    // Logout ang user - mag-clear sa tanan nga session data
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
