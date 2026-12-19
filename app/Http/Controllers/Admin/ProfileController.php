<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    /**
     * Admin Profile Settings View
     */
    public function profile()
    {
        $user = Auth::user();
        return view('admin.profile.index', compact('user'));
    }

    /**
     * Update Admin Profile Info
     */
    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'phone' => 'required|string',
        ]);

        $user->update($validated);
        AuditLog::record('Profile', 'Update Profile', "Admin updated personal profile details");

        return back()->with('success', 'Profile information updated successfully!');
    }

    /**
     * Update Admin Password
     */
    public function updatePassword(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        $isCustomized = Setting::getValue('admin_credentials_customized', '0') === '1';

        if (!Hash::check($validated['current_password'], $user->password)) {
            // Only accept initial default password before custom credentials have been set
            if ($isCustomized || ($validated['current_password'] !== 'admin1234' && $validated['current_password'] !== 'admin123')) {
                return back()->with('error', 'Your current password does not match our records.');
            }
        }

        $user->update([
            'password' => Hash::make($validated['new_password']),
            'must_change_password' => false,
        ]);

        Setting::setValue('admin_credentials_customized', '1');
        Setting::setValue('admin_credentials_updated_at', now()->toDateTimeString());

        AuditLog::record('Profile', 'Password Change', "Admin updated account password");

        return back()->with('success', 'Password updated successfully! Your account is now secured.');
    }

    /**
     * Dedicated User ID & Password Change Page
     */
    public function credentials()
    {
        $user = Auth::user();
        $isCustomized = Setting::getValue('admin_credentials_customized', '0') === '1';
        $lastUpdatedAt = Setting::getValue('admin_credentials_updated_at');

        return view('admin.credentials.index', compact('user', 'isCustomized', 'lastUpdatedAt'));
    }

    /**
     * Replace Admin User ID (Username) and Password — old credentials are permanently removed
     */
    public function updateCredentials(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'new_username' => [
                'required',
                'string',
                'min:3',
                'max:60',
                'regex:/^[A-Za-z0-9._@-]+$/',
                'unique:users,username,' . $user->id,
            ],
            'new_password' => 'required|string|min:6|max:100|confirmed',
        ], [
            'new_username.required' => 'Please enter a new User ID.',
            'new_username.min' => 'User ID must be at least 3 characters long.',
            'new_username.regex' => 'User ID may only contain letters, numbers, dots (.), underscores (_), hyphens (-), and @.',
            'new_username.unique' => 'This User ID is already in use. Please choose another User ID.',
            'new_password.required' => 'Please enter a new password.',
            'new_password.min' => 'New password must be at least 6 characters long.',
            'new_password.confirmed' => 'Confirm Password does not match New Password.',
        ]);

        $oldUsername = (string) ($user->username ?: $user->email ?: 'admin12345');
        $newUsername = trim($validated['new_username']);

        $user->username = $newUsername;
        $user->password = Hash::make($validated['new_password']);
        $user->must_change_password = false;

        // Remove old default email alias (admin@12345) or old username-matching email so old login can never work again
        if (filter_var($newUsername, FILTER_VALIDATE_EMAIL) && !User::where('email', $newUsername)->where('id', '!=', $user->id)->exists()) {
            $user->email = $newUsername;
        } elseif ($user->email === 'admin@12345' || strcasecmp((string) $user->email, $oldUsername) === 0) {
            $safeSlug = strtolower(preg_replace('/[^a-zA-Z0-9._-]/', '', $newUsername)) ?: ('admin' . $user->id);
            $candidateEmail = $safeSlug . '@admin.touchstains.local';
            if (User::where('email', $candidateEmail)->where('id', '!=', $user->id)->exists()) {
                $candidateEmail = $safeSlug . '_' . $user->id . '@admin.touchstains.local';
            }
            $user->email = $candidateEmail;
        }

        $user->save();

        Setting::setValue('admin_credentials_customized', '1');
        Setting::setValue('admin_credentials_updated_at', now()->toDateTimeString());

        // Keep current admin session active cleanly with the updated user record
        Auth::login($user->fresh(), true);
        $request->session()->regenerate();

        AuditLog::record(
            'Security',
            'User ID & Password Changed',
            "Admin login credentials updated: User ID changed from '{$oldUsername}' to '{$newUsername}'. Old credentials removed."
        );

        return redirect()
            ->route('admin.credentials')
            ->with('success', "New User ID ({$newUsername}) & Password saved successfully! Your old User ID and password have been permanently removed.")
            ->with('saved_new_username', $newUsername);
    }

    /**
     * General Website Settings View
     */
    public function settings()
    {
        $settings = Setting::pluck('value', 'key')->toArray();
        return view('admin.settings.index', compact('settings'));
    }

    /**
     * Update General Website Settings
     */
    public function updateSettings(Request $request)
    {
        $data = $request->except(['_token']);

        foreach ($data as $key => $val) {
            $cleanVal = is_array($val)
                ? json_encode($val, JSON_UNESCAPED_UNICODE)
                : trim((string) ($val ?? ''));
            Setting::updateOrCreate(['key' => $key], ['value' => $cleanVal]);
        }

        // Keep Branch & DeliverySetting & WhatsApp setting synchronized with updated store address/phone/email
        try {
            $newAddr = trim((string) ($data['ecommerce_address'] ?? ''));
            $newPhone = trim((string) ($data['ecommerce_phone'] ?? ''));
            $newEmail = trim((string) ($data['ecommerce_email'] ?? ''));

            if ($newAddr !== '' || $newEmail !== '') {
                $branch = \App\Models\Branch::first();
                if ($branch) {
                    if ($newAddr !== '') $branch->address = $newAddr;
                    if ($newEmail !== '') $branch->email = $newEmail;
                    $branch->save();
                }
            }

            if ($newPhone !== '') {
                Setting::setValue('whatsapp', json_encode(['status' => 1, 'number' => $newPhone], JSON_UNESCAPED_UNICODE));
                $deliv = \App\Models\DeliverySetting::first();
                if ($deliv) {
                    $deliv->contact_number = $newPhone;
                    if ($newAddr !== '') {
                        $deliv->warehouse_address = $newAddr;
                    }
                    $deliv->save();
                }
            }
        } catch (\Throwable $e) {
            // Do not fail settings save if optional sync tables are absent
        }

        AuditLog::record('Settings', 'Update Settings', "Updated general website configuration");

        return back()->with('success', 'Website settings updated successfully in database!');
    }
}
