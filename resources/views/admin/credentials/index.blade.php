@extends('admin.layouts.master')

@section('title', 'User ID & Password Change')

@push('styles')
<style>
    .cred-grid {
        display: grid;
        grid-template-columns: 1.55fr 1fr;
        gap: 24px;
        align-items: start;
    }
    @media (max-width: 992px) {
        .cred-grid {
            grid-template-columns: 1fr;
        }
    }
    .cred-label {
        font-size: 12.5px;
        font-weight: 700;
        color: #1E293B;
        display: block;
        margin-bottom: 6px;
    }
    .cred-input-wrap {
        position: relative;
        width: 100%;
        display: flex;
        align-items: center;
    }
    .cred-input {
        width: 100%;
        padding: 11px 42px 11px 14px;
        border: 1.5px solid var(--border);
        border-radius: 10px;
        font-size: 13.5px;
        font-weight: 600;
        color: var(--text-dark);
        background: #F8FAFC;
        transition: all 0.2s;
    }
    .cred-input:focus {
        outline: none;
        border-color: var(--primary);
        background: #fff;
        box-shadow: 0 0 0 3px rgba(37,99,235,0.12);
    }
    .cred-eye-btn {
        position: absolute;
        right: 10px;
        background: none;
        border: none;
        cursor: pointer;
        font-size: 15px;
        color: #64748B;
        padding: 4px;
    }
    .cred-eye-btn:hover { color: #0F172A; }
    .strength-bar-track {
        height: 6px;
        border-radius: 999px;
        background: #E2E8F0;
        overflow: hidden;
        margin-top: 8px;
    }
    .strength-bar-fill {
        height: 100%;
        width: 0%;
        border-radius: 999px;
        transition: width 0.25s ease, background 0.25s ease;
    }
    .status-info-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 11px 0;
        border-bottom: 1px solid #F1F5F9;
        font-size: 13px;
        gap: 12px;
    }
    .status-info-row:last-child { border-bottom: none; }
</style>
@endpush

@section('content')

    <div class="cred-grid">

        <!-- Main Card: Change User ID & Password -->
        <div class="admin-card">
            <div class="admin-card-header" style="margin-bottom:16px">
                <div>
                    <h1 class="admin-card-title">🔑 User ID & Password Change</h1>
                    <p style="font-size:12.5px;color:var(--text-muted);margin-top:3px">
                        Set your new Admin User ID & Password. Once saved, the previous User ID and Password will be permanently removed.
                    </p>
                </div>
            </div>

            @if(session('saved_new_username'))
                <div style="background:#F0FDF4;border:1.5px solid #86EFAC;border-radius:12px;padding:14px 16px;margin-bottom:18px;font-size:13px;color:#166534">
                    <div style="font-weight:800;margin-bottom:4px">🎉 New Admin Login Credentials Active!</div>
                    <div>Active User ID: <code style="background:#DCFCE7;padding:2px 8px;border-radius:6px;font-weight:800;color:#14532D">{{ session('saved_new_username') }}</code></div>
                    <div style="font-size:12px;margin-top:4px;color:#15803D">Previous User ID and password have been completely removed. Use your new credentials on your next login.</div>
                </div>
            @endif

            <form action="{{ route('admin.credentials.update') }}" method="POST" id="credentialsForm" onsubmit="return confirmCredentialsSave()">
                @csrf

                <!-- New User ID -->
                <div style="margin-bottom:18px">
                    <label class="cred-label" for="new_username">New User ID / Username *</label>
                    <div class="cred-input-wrap">
                        <input type="text"
                               id="new_username"
                               name="new_username"
                               class="cred-input"
                               value="{{ old('new_username') }}"
                               placeholder="Enter your new User ID"
                               autocomplete="off"
                               required
                               minlength="3"
                               maxlength="60">
                    </div>
                    <div style="font-size:11.5px;color:var(--text-muted);margin-top:5px">
                        Allowed: letters, numbers, <code>.</code>, <code>_</code>, <code>-</code>, <code>@</code> (min 3 characters, no spaces).
                    </div>
                </div>

                <!-- New Password -->
                <div style="margin-bottom:18px">
                    <label class="cred-label" for="new_password">New Password *</label>
                    <div class="cred-input-wrap">
                        <input type="password"
                               id="new_password"
                               name="new_password"
                               class="cred-input"
                               placeholder="Enter your new password"
                               autocomplete="new-password"
                               required
                               minlength="6"
                               maxlength="100"
                               oninput="evaluatePasswordStrength(); checkPasswordMatch();">
                        <button type="button" class="cred-eye-btn" onclick="toggleFieldVisibility('new_password')" title="Show/Hide Password">👁️</button>
                    </div>
                    <div class="strength-bar-track">
                        <div id="pwdStrengthBar" class="strength-bar-fill"></div>
                    </div>
                    <div id="pwdStrengthText" style="font-size:11.5px;color:var(--text-muted);margin-top:5px">
                        Minimum 6 characters. Mix letters, numbers &amp; symbols for strongest protection.
                    </div>
                </div>

                <!-- Confirm New Password -->
                <div style="margin-bottom:22px">
                    <label class="cred-label" for="new_password_confirmation">Confirm New Password *</label>
                    <div class="cred-input-wrap">
                        <input type="password"
                               id="new_password_confirmation"
                               name="new_password_confirmation"
                               class="cred-input"
                               placeholder="Re-enter your new password"
                               autocomplete="new-password"
                               required
                               minlength="6"
                               maxlength="100"
                               oninput="checkPasswordMatch()">
                        <button type="button" class="cred-eye-btn" onclick="toggleFieldVisibility('new_password_confirmation')" title="Show/Hide Confirm Password">👁️</button>
                    </div>
                    <div id="pwdMatchStatus" style="font-size:11.5px;margin-top:5px;font-weight:700"></div>
                </div>

                <div style="background:#FFFBEB;border:1px solid #FDE68A;color:#92400E;border-radius:10px;padding:11px 14px;font-size:12px;margin-bottom:20px;line-height:1.5">
                    ⚠️ <strong>Important:</strong> Saving this form will immediately remove your previous User ID &amp; Password. Please remember your new User ID and Password before saving.
                </div>

                <button type="submit" class="btn-theme" style="width:100%;justify-content:center;padding:12px 20px;font-size:14px;background:#059669">
                    💾 Save New User ID &amp; Password
                </button>
            </form>
        </div>

        <!-- Side Card: Current Active Login Details & Security Notes -->
        <div class="admin-card">
            <h2 class="admin-card-title" style="margin-bottom:14px">🛡️ Active Login Status</h2>

            <div style="background:#F8FAFC;border:1px solid var(--border);border-radius:12px;padding:14px 16px;margin-bottom:16px">
                <div class="status-info-row">
                    <span style="color:var(--text-muted);font-weight:600">Current User ID</span>
                    <code style="background:#EFF6FF;color:#1D4ED8;padding:4px 10px;border-radius:8px;font-weight:800;font-size:13px">{{ $user->username ?: 'admin12345' }}</code>
                </div>
                <div class="status-info-row">
                    <span style="color:var(--text-muted);font-weight:600">Account Name</span>
                    <strong style="color:var(--text-dark)">{{ $user->name }}</strong>
                </div>
                <div class="status-info-row">
                    <span style="color:var(--text-muted);font-weight:600">Role</span>
                    <span class="status-badge status-info">{{ strtoupper($user->role) }}</span>
                </div>
                <div class="status-info-row">
                    <span style="color:var(--text-muted);font-weight:600">Credential Status</span>
                    @if($isCustomized)
                        <span class="status-badge status-success">✓ Custom Secured</span>
                    @else
                        <span class="status-badge status-warning">⚠ Default Active</span>
                    @endif
                </div>
                <div class="status-info-row">
                    <span style="color:var(--text-muted);font-weight:600">Last Updated</span>
                    <span style="font-size:12px;font-weight:600;color:#334155">
                        {{ $lastUpdatedAt ? \Carbon\Carbon::parse($lastUpdatedAt)->format('d M Y, h:i A') : 'Not changed yet' }}
                    </span>
                </div>
            </div>

            <div style="font-size:12.5px;color:#475569;line-height:1.65">
                <div style="font-weight:800;color:#0F172A;margin-bottom:8px">How it works:</div>
                <ul style="padding-left:18px;margin:0;display:flex;flex-direction:column;gap:6px">
                    <li>Enter your own custom <strong>User ID</strong>, <strong>New Password</strong>, and <strong>Confirm Password</strong>.</li>
                    <li>Click <strong>Save New User ID &amp; Password</strong> to activate immediately.</li>
                    <li>Your previous User ID &amp; Password (including default credentials) are <strong>permanently removed</strong> and will no longer work on the login screen.</li>
                    <li>Passwords are encrypted using secure <strong>bcrypt hashing</strong>.</li>
                </ul>
            </div>
        </div>

    </div>

@endsection

@push('scripts')
<script>
    function toggleFieldVisibility(id) {
        const input = document.getElementById(id);
        if (!input) return;
        input.type = input.type === 'password' ? 'text' : 'password';
    }

    function evaluatePasswordStrength() {
        const pwd = document.getElementById('new_password').value || '';
        const bar = document.getElementById('pwdStrengthBar');
        const txt = document.getElementById('pwdStrengthText');

        let score = 0;
        if (pwd.length >= 6) score++;
        if (pwd.length >= 10) score++;
        if (/[A-Z]/.test(pwd) && /[a-z]/.test(pwd)) score++;
        if (/[0-9]/.test(pwd)) score++;
        if (/[^A-Za-z0-9]/.test(pwd)) score++;

        if (pwd.length === 0) {
            bar.style.width = '0%';
            txt.textContent = 'Minimum 6 characters. Mix letters, numbers & symbols for strongest protection.';
            txt.style.color = '#64748B';
        } else if (score <= 2) {
            bar.style.width = '35%';
            bar.style.background = '#EF4444';
            txt.textContent = 'Weak password — try adding uppercase letters, numbers, or symbols.';
            txt.style.color = '#DC2626';
        } else if (score <= 3) {
            bar.style.width = '68%';
            bar.style.background = '#F59E0B';
            txt.textContent = 'Good password — adding a symbol or extra characters makes it even stronger.';
            txt.style.color = '#D97706';
        } else {
            bar.style.width = '100%';
            bar.style.background = '#10B981';
            txt.textContent = 'Strong password ✓';
            txt.style.color = '#059669';
        }
    }

    function checkPasswordMatch() {
        const pwd = document.getElementById('new_password').value || '';
        const conf = document.getElementById('new_password_confirmation').value || '';
        const el = document.getElementById('pwdMatchStatus');

        if (!conf) {
            el.textContent = '';
            return;
        }
        if (pwd === conf) {
            el.textContent = '✓ Passwords match';
            el.style.color = '#059669';
        } else {
            el.textContent = '✗ Passwords do not match';
            el.style.color = '#DC2626';
        }
    }

    function confirmCredentialsSave() {
        const uid = (document.getElementById('new_username').value || '').trim();
        const pwd = document.getElementById('new_password').value || '';
        const conf = document.getElementById('new_password_confirmation').value || '';

        if (pwd !== conf) {
            alert('Confirm New Password does not match New Password.');
            return false;
        }

        return confirm(
            'Are you sure you want to replace your Admin login credentials?\n\n' +
            'New User ID: ' + uid + '\n\n' +
            'Your previous User ID and Password will be permanently removed.'
        );
    }
</script>
@endpush
