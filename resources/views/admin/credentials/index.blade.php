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
    .cred-input-row {
        display: flex;
        gap: 8px;
        align-items: stretch;
    }
    .cred-input-wrap {
        position: relative;
        flex: 1;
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
    .cred-gen-btn {
        white-space: nowrap;
        background: #EFF6FF;
        color: #1D4ED8;
        border: 1.5px solid #BFDBFE;
        border-radius: 10px;
        padding: 0 14px;
        font-size: 12px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .cred-gen-btn:hover {
        background: #DBEAFE;
        border-color: #93C5FD;
    }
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
    .cred-preview-box {
        background: #0F172A;
        color: #F8FAFC;
        border-radius: 12px;
        padding: 14px 16px;
        margin-bottom: 18px;
        border: 1px solid #334155;
        display: none;
    }
    .cred-preview-box.show { display: block; }
    .cred-preview-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        padding: 4px 0;
        font-size: 12.5px;
    }
    .cred-preview-val {
        font-family: monospace;
        font-size: 13.5px;
        font-weight: 800;
        color: #38BDF8;
        word-break: break-all;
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

        <!-- Main Card: Change / Generate User ID & Password -->
        <div class="admin-card">
            <div class="admin-card-header" style="margin-bottom:16px">
                <div>
                    <h1 class="admin-card-title">🔑 User ID & Password Change</h1>
                    <p style="font-size:12.5px;color:var(--text-muted);margin-top:3px">
                        Set a new Admin User ID & Password. Once saved, the previous User ID and Password will be permanently removed.
                    </p>
                </div>
                <button type="button" class="btn-theme" style="background:linear-gradient(135deg,#7C3AED 0%,#2563EB 100%)" onclick="generateBothCredentials()">
                    ⚡ Auto-Generate Both
                </button>
            </div>

            @if(session('saved_new_username'))
                <div style="background:#F0FDF4;border:1.5px solid #86EFAC;border-radius:12px;padding:14px 16px;margin-bottom:18px;font-size:13px;color:#166534">
                    <div style="font-weight:800;margin-bottom:4px">🎉 New Admin Login Credentials Active!</div>
                    <div>Active User ID: <code style="background:#DCFCE7;padding:2px 8px;border-radius:6px;font-weight:800;color:#14532D">{{ session('saved_new_username') }}</code></div>
                    <div style="font-size:12px;margin-top:4px;color:#15803D">Previous User ID and password have been completely removed. Use your new credentials on your next login.</div>
                </div>
            @endif

            <!-- Generated Credentials Copy Box -->
            <div id="generatedPreviewBox" class="cred-preview-box">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;gap:8px;flex-wrap:wrap">
                    <span style="font-size:12px;font-weight:800;color:#FDE68A">📋 New Credentials Ready — Copy before saving!</span>
                    <button type="button" onclick="copyGeneratedCredentials()" id="copyCredsBtn" style="background:#2563EB;color:#fff;border:none;border-radius:7px;padding:5px 11px;font-size:11.5px;font-weight:700;cursor:pointer">
                        📋 Copy Both
                    </button>
                </div>
                <div class="cred-preview-row">
                    <span style="color:#94A3B8">New User ID:</span>
                    <span class="cred-preview-val" id="previewUserId">—</span>
                </div>
                <div class="cred-preview-row">
                    <span style="color:#94A3B8">New Password:</span>
                    <span class="cred-preview-val" id="previewPassword" style="color:#4ADE80">—</span>
                </div>
            </div>

            <form action="{{ route('admin.credentials.update') }}" method="POST" id="credentialsForm" onsubmit="return confirmCredentialsSave()">
                @csrf

                <!-- New User ID -->
                <div style="margin-bottom:18px">
                    <label class="cred-label" for="new_username">New User ID / Username *</label>
                    <div class="cred-input-row">
                        <div class="cred-input-wrap">
                            <input type="text"
                                   id="new_username"
                                   name="new_username"
                                   class="cred-input"
                                   value="{{ old('new_username') }}"
                                   placeholder="Enter new User ID (e.g. touchstain_owner)"
                                   autocomplete="off"
                                   required
                                   minlength="3"
                                   maxlength="60"
                                   oninput="syncPreview()">
                        </div>
                        <button type="button" class="cred-gen-btn" onclick="generateUserId()" title="Generate random User ID">
                            🎲 Generate ID
                        </button>
                    </div>
                    <div style="font-size:11.5px;color:var(--text-muted);margin-top:5px">
                        Allowed: letters, numbers, <code>.</code>, <code>_</code>, <code>-</code>, <code>@</code> (min 3 characters, no spaces).
                    </div>
                </div>

                <!-- New Password -->
                <div style="margin-bottom:18px">
                    <label class="cred-label" for="new_password">New Password *</label>
                    <div class="cred-input-row">
                        <div class="cred-input-wrap">
                            <input type="password"
                                   id="new_password"
                                   name="new_password"
                                   class="cred-input"
                                   placeholder="Enter or generate a strong new password"
                                   autocomplete="new-password"
                                   required
                                   minlength="6"
                                   maxlength="100"
                                   oninput="evaluatePasswordStrength(); checkPasswordMatch(); syncPreview();">
                            <button type="button" class="cred-eye-btn" onclick="toggleFieldVisibility('new_password')" title="Show/Hide Password">👁️</button>
                        </div>
                        <button type="button" class="cred-gen-btn" onclick="generateStrongPassword()" title="Generate strong password">
                            🔐 Generate Password
                        </button>
                    </div>
                    <div class="strength-bar-track">
                        <div id="pwdStrengthBar" class="strength-bar-fill"></div>
                    </div>
                    <div id="pwdStrengthText" style="font-size:11.5px;color:var(--text-muted);margin-top:5px">
                        Minimum 6 characters. Mix letters, numbers & symbols for strongest protection.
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
                    ⚠️ <strong>Important:</strong> Saving this form will immediately delete your old User ID & Password. Please note down or copy your new User ID and Password before saving.
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap">
                    <button type="submit" class="btn-theme" style="flex:1;justify-content:center;padding:12px 20px;font-size:14px;background:#059669">
                        💾 Save New User ID & Password
                    </button>
                    <button type="button" class="btn-secondary" onclick="copyGeneratedCredentials()" style="padding:12px 16px">
                        📋 Copy Credentials
                    </button>
                </div>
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
                    <li>Enter your own custom <strong>User ID</strong> & <strong>Password</strong>, or click <strong>Auto-Generate</strong>.</li>
                    <li>Click <strong>Save New User ID & Password</strong> to activate immediately.</li>
                    <li>Your previous User ID & Password (including default credentials) are <strong>permanently removed</strong> and will no longer work on the login screen.</li>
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

    function randomFrom(charset, length) {
        const array = new Uint32Array(length);
        if (window.crypto && window.crypto.getRandomValues) {
            window.crypto.getRandomValues(array);
        } else {
            for (let i = 0; i < length; i++) {
                array[i] = Math.floor(Math.random() * 4294967295);
            }
        }
        let out = '';
        for (let i = 0; i < length; i++) {
            out += charset[array[i] % charset.length];
        }
        return out;
    }

    function generateUserId() {
        const prefix = 'ts_admin_';
        const suffix = randomFrom('abcdefghjkmnpqrstuvwxyz23456789', 5);
        const input = document.getElementById('new_username');
        input.value = prefix + suffix;
        syncPreview(true);
    }

    function generateStrongPassword() {
        const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        const lower = 'abcdefghijkmnopqrstuvwxyz';
        const digits = '23456789';
        const symbols = '@#$%&*!';
        const all = upper + lower + digits + symbols;

        let chars = [
            randomFrom(upper, 1),
            randomFrom(lower, 1),
            randomFrom(digits, 1),
            randomFrom(symbols, 1),
            ...randomFrom(all, 8).split('')
        ];

        // Fisher-Yates shuffle
        for (let i = chars.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [chars[i], chars[j]] = [chars[j], chars[i]];
        }

        const pwd = chars.join('');
        const pwdInput = document.getElementById('new_password');
        const confirmInput = document.getElementById('new_password_confirmation');
        pwdInput.value = pwd;
        confirmInput.value = pwd;
        pwdInput.type = 'text';
        confirmInput.type = 'text';

        evaluatePasswordStrength();
        checkPasswordMatch();
        syncPreview(true);
    }

    function generateBothCredentials() {
        generateUserId();
        generateStrongPassword();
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

    function syncPreview(forceShow) {
        const uid = (document.getElementById('new_username').value || '').trim();
        const pwd = document.getElementById('new_password').value || '';
        const box = document.getElementById('generatedPreviewBox');
        document.getElementById('previewUserId').textContent = uid || '—';
        document.getElementById('previewPassword').textContent = pwd || '—';

        if (forceShow || (uid && pwd)) {
            box.classList.add('show');
        }
    }

    function copyGeneratedCredentials() {
        const uid = (document.getElementById('new_username').value || '').trim();
        const pwd = document.getElementById('new_password').value || '';
        if (!uid && !pwd) {
            alert('Please enter or generate a User ID and Password first.');
            return;
        }
        const text = 'TOUCHSTAINS Admin Login\nUser ID: ' + uid + '\nPassword: ' + pwd;
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function() {
                const btn = document.getElementById('copyCredsBtn');
                if (btn) {
                    const old = btn.textContent;
                    btn.textContent = '✅ Copied!';
                    setTimeout(function() { btn.textContent = old; }, 2000);
                }
            });
        } else {
            window.prompt('Copy your new credentials:', text);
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
