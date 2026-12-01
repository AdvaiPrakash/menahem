<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * Show the admin login form.
     */
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    /**
     * Handle admin login attempt.
     */
    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($validated['email']);
        $password = $validated['password'];
        $remember = $request->boolean('remember');

        try {
            // Look up by email, by name, or if 'admin', map to primary admin account
            $user = User::where(function ($query) use ($login) {
                $query->where('email', $login)
                    ->orWhere('name', $login);

                if (strtolower($login) === 'admin') {
                    $query->orWhere('role', UserRole::Admin);
                }
            })->whereIn('role', [UserRole::Admin, UserRole::Editor, UserRole::Viewer])->first();

            if ($user && Hash::check($password, $user->password)) {
                Auth::guard('admin')->login($user, $remember);
                $request->session()->regenerate();
                $user->update(['last_login_at' => now()]);

                return redirect()->intended(route('admin.dashboard'))
                    ->with('success', 'Welcome back, '.$user->name.'!');
            }
        } catch (\Throwable $e) {
            \Log::error('Admin login database connection error: '.$e->getMessage());

            return back()->withErrors([
                'email' => 'Database connection error: '.$e->getMessage(),
            ])->onlyInput('email');
        }

        return back()->withErrors([
            'email' => 'The provided credentials do not match our records.',
        ])->onlyInput('email');
    }

    /**
     * Handle admin logout.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')
            ->with('success', 'You have been safely logged out.');
    }
}
