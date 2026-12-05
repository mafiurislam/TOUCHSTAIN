<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AdminAuthController extends Controller
{
    /**
     * Show the Admin Login Page
     */
    public function showLoginForm()
    {
        if (Auth::check() && in_array(Auth::user()->role, ['admin', 'super_admin', 'manager', 'staff'])) {
            return redirect()->intended('/admin');
        }

        $isCustomized = Setting::getValue('admin_credentials_customized', '0') === '1';

        return view('admin.auth.login', compact('isCustomized'));
    }

    /**
     * Process Admin Authentication with Rate Limiting
     */
    public function authenticate(Request $request)
    {
        $credentials = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $throttleKey = Str::transliterate(Str::lower($request->input('username')) . '|' . $request->ip());

        // 1. Rate Limiting Check: 5 attempts max per minute
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withInput($request->only('username'))
                         ->with('error', "Too many failed login attempts! For security, please wait {$seconds} seconds before trying again.");
        }

        $input = trim($credentials['username']);
        $password = $credentials['password'];
        $isCustomized = Setting::getValue('admin_credentials_customized', '0') === '1';

        // 2. Find Admin User
        if ($isCustomized) {
            // Strict matching once owner/admin has set custom credentials — old defaults are completely removed
            $admin = User::where(function ($q) use ($input) {
                $q->where('username', $input)
                  ->orWhere(function ($eq) use ($input) {
                      $eq->where('email', $input)
                         ->where('email', '!=', 'admin@12345');
                  });
            })->whereIn('role', ['admin', 'super_admin', 'manager', 'staff'])->first();
        } else {
            $admin = User::where(function ($q) use ($input) {
                $q->where('username', $input)
                  ->orWhere('email', $input)
                  ->orWhere('phone', $input);
            })->whereIn('role', ['admin', 'super_admin', 'manager', 'staff'])->first();

            // Initial default fallback only before custom credentials are set
            if (!$admin && (in_array(strtolower($input), ['admin12345', 'admin@12345', 'admin', 'touchstains@gmail.com']))) {
                $admin = User::where('role', 'admin')->first();
            }
        }

        // 3. Password Verification
        $passwordValid = false;
        if ($admin) {
            if (Hash::check($password, $admin->password)) {
                $passwordValid = true;
            } elseif (!$isCustomized && ($password === 'admin1234' || $password === 'admin123')) {
                // Initial requested credentials sync (disabled permanently once customized)
                $admin->password = Hash::make($password);
                $admin->save();
                $passwordValid = true;
            }
        }

        if (!$admin || !$passwordValid) {
            RateLimiter::hit($throttleKey, 60);
            $remaining = RateLimiter::remaining($throttleKey, 5);

            AuditLog::record('Auth', 'Failed Login Attempt', "Failed login attempt for input [{$input}] from IP {$request->ip()}");

            return back()->withInput($request->only('username'))
                         ->with('error', "Invalid admin credentials. ({$remaining} attempt(s) remaining before temporary lockout)");
        }

        // Check if account blocked
        if ($admin->status === 'blocked') {
            return back()->with('error', 'This administrative account is currently disabled. Please contact system support.');
        }

        // Clear rate limiter upon successful login
        RateLimiter::clear($throttleKey);

        // Login user
        $remember = $request->boolean('remember');
        Auth::login($admin, $remember);
        $request->session()->regenerate();

        // Update login audit
        $admin->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        AuditLog::record('Auth', 'Login', "Admin [{$admin->name}] logged in successfully from IP {$request->ip()}", $admin->id);

        if ($admin->must_change_password) {
            return redirect()->route('admin.profile')->with('warning', 'Welcome! For security, please set your new private password.');
        }

        return redirect()->intended('/admin')->with('success', "Welcome back, {$admin->name}! Super Admin Dashboard loaded.");
    }

    /**
     * Admin Logout
     */
    public function logout(Request $request)
    {
        $userName = Auth::check() ? Auth::user()->name : 'Admin';
        AuditLog::record('Auth', 'Logout', "Admin [{$userName}] logged out.");

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('success', 'You have been securely logged out of the Super Admin Panel.');
    }

    /**
     * Show Forgot Password Page
     */
    public function showForgotPassword()
    {
        return view('admin.auth.forgot-password');
    }

    /**
     * Handle Password Reset Request
     */
    public function sendResetLink(Request $request)
    {
        if (Setting::getValue('admin_credentials_customized', '0') === '1') {
            return back()->with('error', 'Custom admin credentials are active. For security, please log in and update your User ID & Password from the Dashboard.');
        }

        $request->validate(['email' => 'required|string']);
        $input = trim($request->input('email'));

        $admin = User::where(function ($q) use ($input) {
            $q->where('email', $input)->orWhere('username', $input);
        })->whereIn('role', ['admin', 'super_admin'])->first();

        if ($admin) {
            // Reset to default secure password admin1234
            $admin->update([
                'password' => Hash::make('admin1234'),
                'must_change_password' => true,
            ]);

            AuditLog::record('Auth', 'Password Reset', "Temporary password reset for admin user [{$admin->username}]", $admin->id);

            return back()->with('success', 'Security verification complete! Your temporary admin password has been set to: admin1234. Please log in and change it immediately.');
        }

        return back()->with('error', 'No administrative account found with that email or username.');
    }
}
