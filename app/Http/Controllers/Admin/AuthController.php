<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Mail\AdminLoginOtpMail;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdminCaptchaService;
use App\Services\EmailDispatchService;
use App\Services\EmailErrorSanitizer;
use App\Services\InquiryReplyService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public const MAX_LOGIN_ATTEMPTS = 5;

    public const LOGIN_DECAY_SECONDS = 300;

    public const OTP_TTL_MINUTES = 5;

    public const OTP_MAX_ATTEMPTS = 5;

    public const OTP_RESEND_COOLDOWN_SECONDS = 60;

    public const OTP_MAX_RESENDS = 5;

    public function __construct(
        protected AdminCaptchaService $captchaService,
        protected InquiryReplyService $inquiryReplyService
    ) {}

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
     * Serve a fresh server-side SVG CAPTCHA image.
     */
    public function captcha(Request $request): Response
    {
        $svg = $this->captchaService->generateSvg($request);

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        ]);
    }

    /**
     * Step 1: Validate CAPTCHA, rate limits, and credentials, then send Admin Email OTP.
     */
    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'captcha' => ['required', 'string', 'max:20'],
        ]);

        $login = trim($validated['email']);
        $password = $validated['password'];
        $remember = $request->boolean('remember');
        $throttleKey = 'admin-login:'.strtolower($login).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ])->onlyInput('email');
        }

        if (! $this->captchaService->verify($request, $validated['captcha'])) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

            return back()->withErrors([
                'captcha' => 'Invalid or expired CAPTCHA answer. Please try again.',
            ])->onlyInput('email');
        }

        try {
            // Look up by email, by name, or if 'admin', map to primary admin account
            $user = User::where(function ($query) use ($login) {
                $query->where('email', $login)
                    ->orWhere('name', $login);

                if (strtolower($login) === 'admin') {
                    $query->orWhere('role', UserRole::Admin);
                }
            })->whereIn('role', [UserRole::Admin, UserRole::Editor, UserRole::Viewer])->first();

            if (! $user || ! Hash::check($password, $user->password)) {
                RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

                return back()->withErrors([
                    'email' => 'The provided credentials do not match our records.',
                ])->onlyInput('email');
            }
        } catch (\Throwable $e) {
            Log::error('Admin login database connection error: '.$e->getMessage());

            return back()->withErrors([
                'email' => 'Unable to verify credentials right now. Please try again.',
            ])->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);

        $otp = (string) random_int(100000, 999999);
        $token = Str::random(40);
        $now = Carbon::now();

        $pending = [
            'user_id' => $user->id,
            'remember' => $remember,
            'otp_hash' => Hash::make($otp),
            'expires_at' => $now->copy()->addMinutes(self::OTP_TTL_MINUTES)->toIso8601String(),
            'attempts' => 0,
            'resend_count' => 0,
            'last_sent_at' => $now->toIso8601String(),
        ];

        try {
            $this->sendAdminOtpEmail($user, $otp);
        } catch (\Throwable $e) {
            Log::error('Admin login OTP email failed', [
                'user_id' => $user->id,
                'error' => app(EmailErrorSanitizer::class)->sanitize($e->getMessage()),
            ]);

            $isQuota = str_contains(strtolower($e->getMessage()), 'limit')
                || str_contains(strtolower($e->getMessage()), 'quota');

            return back()->withErrors([
                'email' => $isQuota
                    ? 'Verification emails are temporarily unavailable because the daily email sending limit has been reached. Please try again later.'
                    : 'Unable to send verification OTP to the administrator email. Please check mail settings.',
            ])->onlyInput('email');
        }

        Cache::put($this->pendingOtpCacheKey($token), $pending, now()->addMinutes(15));
        $request->session()->put('pending_admin_login_token', $token);

        return redirect()->route('admin.login.verify')
            ->with('success', 'Credentials verified. Enter the 6-digit OTP sent to '.$this->maskEmail((string) $user->email).'.');
    }

    /**
     * Show the Admin Email OTP verification form.
     */
    public function showOtpForm(Request $request): View|RedirectResponse
    {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        $token = (string) $request->session()->get('pending_admin_login_token', '');
        $pending = $token !== '' ? Cache::get($this->pendingOtpCacheKey($token)) : null;

        if (! is_array($pending) || empty($pending['user_id'])) {
            return redirect()->route('admin.login')
                ->with('error', 'Your verification session has expired. Please sign in again.');
        }

        $user = User::find($pending['user_id']);
        if (! $user || $user->isCustomer()) {
            Cache::forget($this->pendingOtpCacheKey($token));
            $request->session()->forget('pending_admin_login_token');

            return redirect()->route('admin.login')
                ->with('error', 'Invalid administrator account.');
        }

        $lastSent = Carbon::parse($pending['last_sent_at']);
        $cooldownRemaining = max(0, self::OTP_RESEND_COOLDOWN_SECONDS - (int) $lastSent->diffInSeconds(Carbon::now()));

        return view('admin.auth.verify-otp', [
            'maskedEmail' => $this->maskEmail((string) $user->email),
            'expiresInMinutes' => self::OTP_TTL_MINUTES,
            'cooldownRemaining' => $cooldownRemaining,
        ]);
    }

    /**
     * Step 2: Verify Admin Email OTP and establish authenticated admin session.
     */
    public function verifyOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.digits' => 'Please enter the 6-digit verification code sent to your email.',
        ]);

        $token = (string) $request->session()->get('pending_admin_login_token', '');
        $cacheKey = $token !== '' ? $this->pendingOtpCacheKey($token) : '';
        $pending = $cacheKey !== '' ? Cache::get($cacheKey) : null;

        if (! is_array($pending) || empty($pending['user_id'])) {
            return redirect()->route('admin.login')
                ->with('error', 'Your verification session has expired. Please sign in again.');
        }

        if (Carbon::now()->isAfter(Carbon::parse($pending['expires_at']))) {
            return back()->withErrors([
                'otp' => 'This OTP has expired. Please request a new OTP.',
            ]);
        }

        if ((int) ($pending['attempts'] ?? 0) >= self::OTP_MAX_ATTEMPTS) {
            return back()->withErrors([
                'otp' => 'Maximum OTP attempts exceeded. Please request a new OTP or sign in again.',
            ]);
        }

        if (! Hash::check((string) $validated['otp'], (string) $pending['otp_hash'])) {
            $pending['attempts'] = ((int) ($pending['attempts'] ?? 0)) + 1;
            Cache::put($cacheKey, $pending, now()->addMinutes(15));

            $remaining = max(0, self::OTP_MAX_ATTEMPTS - $pending['attempts']);

            return back()->withErrors([
                'otp' => $remaining > 0
                    ? "Invalid OTP. {$remaining} attempt(s) remaining."
                    : 'Invalid OTP. Maximum attempts reached; please request a new OTP.',
            ]);
        }

        $user = User::where('id', $pending['user_id'])
            ->whereIn('role', [UserRole::Admin, UserRole::Editor, UserRole::Viewer])
            ->first();

        if (! $user) {
            Cache::forget($cacheKey);
            $request->session()->forget('pending_admin_login_token');

            return redirect()->route('admin.login')
                ->with('error', 'Administrator account not found.');
        }

        Cache::forget($cacheKey);
        $request->session()->forget('pending_admin_login_token');

        Auth::guard('admin')->login($user, (bool) ($pending['remember'] ?? false));
        $request->session()->regenerate();
        $user->update(['last_login_at' => now()]);

        return redirect()->intended(route('admin.dashboard'))
            ->with('success', 'Welcome back, '.$user->name.'!');
    }

    /**
     * Resend a fresh Admin Login OTP with cooldown and resend cap.
     */
    public function resendOtp(Request $request): RedirectResponse
    {
        $token = (string) $request->session()->get('pending_admin_login_token', '');
        $cacheKey = $token !== '' ? $this->pendingOtpCacheKey($token) : '';
        $pending = $cacheKey !== '' ? Cache::get($cacheKey) : null;

        if (! is_array($pending) || empty($pending['user_id'])) {
            return redirect()->route('admin.login')
                ->with('error', 'Your verification session has expired. Please sign in again.');
        }

        if ((int) ($pending['resend_count'] ?? 0) >= self::OTP_MAX_RESENDS) {
            return back()->withErrors([
                'otp' => 'Maximum OTP resend limit reached. Please sign in again.',
            ]);
        }

        $lastSent = Carbon::parse($pending['last_sent_at']);
        $elapsed = (int) $lastSent->diffInSeconds(Carbon::now());
        if ($elapsed < self::OTP_RESEND_COOLDOWN_SECONDS) {
            $wait = self::OTP_RESEND_COOLDOWN_SECONDS - $elapsed;

            return back()->withErrors([
                'otp' => "Please wait {$wait} second(s) before requesting another OTP.",
            ]);
        }

        $user = User::find($pending['user_id']);
        if (! $user || $user->isCustomer()) {
            return redirect()->route('admin.login')
                ->with('error', 'Invalid administrator account.');
        }

        $otp = (string) random_int(100000, 999999);
        $now = Carbon::now();

        try {
            $this->sendAdminOtpEmail($user, $otp);
        } catch (\Throwable $e) {
            Log::error('Admin login OTP resend failed', [
                'user_id' => $user->id,
                'error' => app(EmailErrorSanitizer::class)->sanitize($e->getMessage()),
            ]);

            $isQuota = str_contains(strtolower($e->getMessage()), 'limit')
                || str_contains(strtolower($e->getMessage()), 'quota');

            return back()->withErrors([
                'otp' => $isQuota
                    ? 'Verification emails are temporarily unavailable because the daily email sending limit has been reached. Please try again later.'
                    : 'Unable to resend OTP right now. Please try again.',
            ]);
        }

        $pending['otp_hash'] = Hash::make($otp);
        $pending['expires_at'] = $now->copy()->addMinutes(self::OTP_TTL_MINUTES)->toIso8601String();
        $pending['attempts'] = 0;
        $pending['resend_count'] = ((int) ($pending['resend_count'] ?? 0)) + 1;
        $pending['last_sent_at'] = $now->toIso8601String();

        Cache::put($cacheKey, $pending, now()->addMinutes(15));

        return back()->with('success', 'A new verification code has been sent to '.$this->maskEmail((string) $user->email).'.');
    }

    /**
     * Handle admin logout without disrupting a separate customer session if present.
     */
    public function logout(Request $request): RedirectResponse
    {
        $pendingToken = (string) $request->session()->pull('pending_admin_login_token', '');
        if ($pendingToken !== '') {
            Cache::forget($this->pendingOtpCacheKey($pendingToken));
        }

        Auth::guard('admin')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')
            ->with('success', 'You have been safely logged out.');
    }

    protected function pendingOtpCacheKey(string $token): string
    {
        return "admin_login_otp:{$token}";
    }

    protected function maskEmail(string $email): string
    {
        $parts = explode('@', $email);
        if (count($parts) !== 2) {
            return '***';
        }

        $local = $parts[0];
        $maskedLocal = strlen($local) > 2
            ? substr($local, 0, 2).str_repeat('*', max(2, strlen($local) - 2))
            : substr($local, 0, 1).'*';

        return $maskedLocal.'@'.$parts[1];
    }

    protected function sendAdminOtpEmail(User $user, string $otp): void
    {
        $fromAddress = (string) config('mail.enquiry_from.address', 'info@menahem.co.in');
        $businessName = (string) (Setting::get('seller_name') ?: 'MENAHEM');

        $mailable = new AdminLoginOtpMail(
            adminName: $user->name,
            otp: $otp,
            expiresInMinutes: self::OTP_TTL_MINUTES,
            businessName: $businessName,
            fromAddress: $fromAddress,
        );

        $result = app(EmailDispatchService::class)->sendOtpSynchronously(
            emailType: 'admin_otp',
            toAddress: (string) $user->email,
            toName: $user->name,
            subject: "{$otp} is your {$businessName} Admin Login OTP",
            mailable: $mailable,
            emailable: $user,
        );

        if (! $result['success']) {
            throw new \RuntimeException((string) ($result['error'] ?? 'Failed to send admin OTP email.'));
        }
    }
}
