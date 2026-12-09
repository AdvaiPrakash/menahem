<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Mail\CustomerSignupOtpMail;
use App\Models\AdminNotification;
use App\Models\Setting;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Services\CartService;
use App\Services\CustomerLeadService;
use App\Services\EmailDispatchService;
use App\Services\EmailErrorSanitizer;
use App\Services\InquiryReplyService;
use App\Support\PhoneNumberNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CustomerAuthController extends Controller
{
    public const MAX_LOGIN_ATTEMPTS = 5;

    public const LOGIN_DECAY_SECONDS = 300;

    public const OTP_TTL_MINUTES = 10;

    public const OTP_MAX_ATTEMPTS = 5;

    public const OTP_RESEND_COOLDOWN_SECONDS = 60;

    public const OTP_MAX_RESENDS = 5;

    public function __construct(
        protected CustomerLeadService $leadService,
        protected CartService $cartService,
        protected InquiryReplyService $inquiryReplyService
    ) {}

    /**
     * Show customer login modal / page.
     */
    public function showLoginForm(): View
    {
        $content = require resource_path('content.php');

        return view('auth.customer-login', [
            'content' => $content,
        ]);
    }

    /**
     * Show customer registration page.
     */
    public function showRegisterForm(): View
    {
        $content = require resource_path('content.php');

        return view('auth.customer-register', [
            'content' => $content,
        ]);
    }

    /**
     * Handle customer login submission (supports Email Address or Username).
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $identifier = strtolower(trim($credentials['email']));
        $remember = $request->boolean('remember');
        $throttleKey = 'customer-login:'.$identifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ])->withInput($request->except('password'));
        }

        $user = User::whereRaw('LOWER(email) = ?', [$identifier])
            ->orWhere(function ($query) use ($identifier): void {
                $query->where('role', UserRole::Customer)
                    ->whereRaw('LOWER(name) = ?', [$identifier]);
            })
            ->first();

        if ($user && Hash::check($credentials['password'], (string) $user->password)) {
            if (! $user->isCustomer()) {
                RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

                return back()->withErrors([
                    'email' => 'Please use the administration portal to sign in.',
                ])->withInput($request->except('password'));
            }

            RateLimiter::clear($throttleKey);

            Auth::guard('web')->login($user, $remember);
            $request->session()->regenerate();
            $request->session()->forget(['guest_mode', 'guest_name']);
            $user->update(['last_login_at' => Carbon::now()]);

            // Sync with customer leads
            $this->leadService->recordLeadFromUser($user, $user->customer_type ?: 'registered');

            // Merge guest cart with customer account, then rotate guest token so it cannot be reused
            $guestToken = $this->cartService->resolveGuestToken($request);
            $this->cartService->mergeGuestCartToUser($guestToken, $user);
            $this->cartService->rotateGuestToken($request);

            // Redirect to intended or account
            return redirect()->intended(route('account.orders'))
                ->with('success', "Welcome back, {$user->name}!");
        }

        RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

        return back()->withErrors([
            'email' => 'The provided credentials do not match our customer records.',
        ])->withInput($request->except('password'));
    }

    /**
     * Handle customer registration submission by sending an Email OTP.
     */
    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', new PhoneNumber],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $email = strtolower(trim($validated['email']));
        $derivedName = trim((string) ($validated['name'] ?? ''));
        if ($derivedName === '') {
            $localPart = strstr($email, '@', true) ?: 'Customer';
            $derivedName = Str::title(trim(str_replace(['.', '_', '-'], ' ', $localPart))) ?: 'Customer';
        }

        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return back()->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['email' => 'An account with this email address already exists. Please sign in instead.']);
        }

        $otp = (string) random_int(100000, 999999);
        $token = Str::random(40);
        $now = Carbon::now();

        $pendingData = [
            'name' => $derivedName,
            'email' => $email,
            'phone' => ! empty($validated['phone']) ? (PhoneNumberNormalizer::normalize($validated['phone']) ?? trim((string) $validated['phone'])) : null,
            'password_hash' => Hash::make($validated['password']),
            'otp_hash' => Hash::make($otp),
            'expires_at' => $now->copy()->addMinutes(self::OTP_TTL_MINUTES)->toIso8601String(),
            'attempts' => 0,
            'resend_count' => 0,
            'last_sent_at' => $now->toIso8601String(),
        ];

        try {
            $this->sendOtpEmail($pendingData['name'], $email, $otp);
        } catch (\Throwable $e) {
            Log::error('Customer signup OTP email failed', [
                'email' => $email,
                'error' => app(EmailErrorSanitizer::class)->sanitize($e->getMessage()),
            ]);

            $isQuota = str_contains(strtolower($e->getMessage()), 'limit')
                || str_contains(strtolower($e->getMessage()), 'quota');

            return back()->withInput($request->except('password', 'password_confirmation'))
                ->withErrors([
                    'email' => $isQuota
                        ? 'Verification emails are temporarily unavailable because the daily sending limit has been reached. Please try again later or sign in with Google.'
                        : 'Unable to send verification OTP right now. Please try again in a moment.',
                ]);
        }

        Cache::put($this->pendingRegistrationCacheKey($token), $pendingData, now()->addMinutes(30));
        $request->session()->put('pending_registration_token', $token);

        return redirect()->route('customer.register.verify')
            ->with('success', "We sent a 6-digit verification code to {$email}.");
    }

    /**
     * Show the Email OTP verification screen for pending manual signup.
     */
    public function showOtpVerificationForm(Request $request): View|RedirectResponse
    {
        $token = (string) $request->session()->get('pending_registration_token', '');
        $pending = $token !== '' ? Cache::get($this->pendingRegistrationCacheKey($token)) : null;

        if (! is_array($pending) || empty($pending['email'])) {
            return redirect()->route('customer.register')
                ->with('error', 'Your signup session expired. Please enter your details to receive a new OTP.');
        }

        $content = require resource_path('content.php');
        $lastSent = Carbon::parse($pending['last_sent_at']);
        $cooldownRemaining = max(0, self::OTP_RESEND_COOLDOWN_SECONDS - (int) $lastSent->diffInSeconds(Carbon::now()));

        return view('auth.customer-register-verify', [
            'content' => $content,
            'email' => $pending['email'],
            'expiresInMinutes' => self::OTP_TTL_MINUTES,
            'cooldownRemaining' => $cooldownRemaining,
        ]);
    }

    /**
     * Verify the Email OTP and complete customer account creation atomically.
     */
    public function verifyRegistrationOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'otp' => ['required', 'digits:6'],
        ], [
            'otp.digits' => 'Please enter the 6-digit verification code sent to your email.',
        ]);

        $token = (string) $request->session()->get('pending_registration_token', '');
        $cacheKey = $token !== '' ? $this->pendingRegistrationCacheKey($token) : '';
        $pending = $cacheKey !== '' ? Cache::get($cacheKey) : null;

        if (! is_array($pending) || empty($pending['email'])) {
            return redirect()->route('customer.register')
                ->with('error', 'Your signup session expired. Please register again.');
        }

        if (Carbon::now()->isAfter(Carbon::parse($pending['expires_at']))) {
            return back()->withErrors([
                'otp' => 'This verification code has expired. Please click Resend OTP to receive a new code.',
            ]);
        }

        if ((int) ($pending['attempts'] ?? 0) >= self::OTP_MAX_ATTEMPTS) {
            return back()->withErrors([
                'otp' => 'Maximum OTP verification attempts exceeded. Please click Resend OTP to get a new code.',
            ]);
        }

        if (! Hash::check((string) $validated['otp'], (string) $pending['otp_hash'])) {
            $pending['attempts'] = ((int) ($pending['attempts'] ?? 0)) + 1;
            Cache::put($cacheKey, $pending, now()->addMinutes(30));

            $remaining = max(0, self::OTP_MAX_ATTEMPTS - $pending['attempts']);

            return back()->withErrors([
                'otp' => $remaining > 0
                    ? "Invalid verification code. {$remaining} attempt(s) remaining."
                    : 'Invalid verification code. Maximum attempts reached; please resend a new OTP.',
            ]);
        }

        $email = strtolower(trim((string) $pending['email']));
        $lock = Cache::lock("signup_complete:{$email}", 10);

        $user = $lock->block(5, function () use ($pending, $email): User {
            return DB::transaction(function () use ($pending, $email): User {
                $existing = User::where('email', $email)->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->isCustomer() && ! $existing->email_verified_at) {
                        $existing->update(['email_verified_at' => Carbon::now()]);
                    }

                    return $existing;
                }

                return User::create([
                    'name' => $pending['name'],
                    'email' => $email,
                    'email_verified_at' => Carbon::now(),
                    'phone' => $pending['phone'] ?? null,
                    'password' => $pending['password_hash'],
                    'role' => UserRole::Customer,
                    'customer_type' => 'registered',
                    'last_login_at' => Carbon::now(),
                ]);
            });
        });

        Cache::forget($cacheKey);
        $request->session()->forget('pending_registration_token');

        if (! $user->isCustomer()) {
            return redirect()->route('customer.login')
                ->withErrors(['email' => 'Please use the administration portal to sign in.']);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->forget(['guest_mode', 'guest_name']);

        $this->leadService->recordLeadFromUser($user, 'registered');

        if ($user->wasRecentlyCreated) {
            AdminNotification::create([
                'event_key' => 'customer_registered:'.$user->id,
                'type' => 'customer',
                'event_name' => 'customer_registered',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'title' => 'New Customer Registered',
                'message' => "{$user->name} ({$user->email}) verified email and created an account.",
                'url' => route('admin.customers.show', $user),
                'payload' => [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'occurred_at' => Carbon::now(),
            ]);
        }

        $guestToken = $this->cartService->resolveGuestToken($request);
        $this->cartService->mergeGuestCartToUser($guestToken, $user);
        $this->cartService->rotateGuestToken($request);

        return redirect()->intended(route('account.orders'))
            ->with('success', 'Email verified and your customer account has been created!');
    }

    /**
     * Resend a fresh Email OTP for a pending manual signup.
     */
    public function resendRegistrationOtp(Request $request): RedirectResponse
    {
        $token = (string) $request->session()->get('pending_registration_token', '');
        $cacheKey = $token !== '' ? $this->pendingRegistrationCacheKey($token) : '';
        $pending = $cacheKey !== '' ? Cache::get($cacheKey) : null;

        if (! is_array($pending) || empty($pending['email'])) {
            return redirect()->route('customer.register')
                ->with('error', 'Your signup session expired. Please register again.');
        }

        if ((int) ($pending['resend_count'] ?? 0) >= self::OTP_MAX_RESENDS) {
            return back()->withErrors([
                'otp' => 'Maximum OTP resend limit reached. Please start registration again.',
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

        $otp = (string) random_int(100000, 999999);
        $now = Carbon::now();

        try {
            $this->sendOtpEmail((string) $pending['name'], (string) $pending['email'], $otp);
        } catch (\Throwable $e) {
            Log::error('Customer signup OTP resend failed', [
                'email' => $pending['email'],
                'error' => app(EmailErrorSanitizer::class)->sanitize($e->getMessage()),
            ]);

            $isQuota = str_contains(strtolower($e->getMessage()), 'limit')
                || str_contains(strtolower($e->getMessage()), 'quota');

            return back()->withErrors([
                'otp' => $isQuota
                    ? 'Verification emails are temporarily unavailable because the daily sending limit has been reached. Please try again later or sign in with Google.'
                    : 'Unable to resend verification OTP right now. Please try again.',
            ]);
        }

        $pending['otp_hash'] = Hash::make($otp);
        $pending['expires_at'] = $now->copy()->addMinutes(self::OTP_TTL_MINUTES)->toIso8601String();
        $pending['attempts'] = 0;
        $pending['resend_count'] = ((int) ($pending['resend_count'] ?? 0)) + 1;
        $pending['last_sent_at'] = $now->toIso8601String();

        Cache::put($cacheKey, $pending, now()->addMinutes(30));

        return back()->with('success', "A new verification code has been sent to {$pending['email']}.");
    }

    protected function pendingRegistrationCacheKey(string $token): string
    {
        return "customer_signup_otp:{$token}";
    }

    protected function sendOtpEmail(string $customerName, string $toAddress, string $otp): void
    {
        $fromAddress = (string) config('mail.enquiry_from.address', 'info@menahem.co.in');
        $businessName = (string) (Setting::get('seller_name') ?: 'MENAHEM');

        $mailable = new CustomerSignupOtpMail(
            customerName: $customerName,
            otp: $otp,
            expiresInMinutes: self::OTP_TTL_MINUTES,
            businessName: $businessName,
            fromAddress: $fromAddress,
        );

        $result = app(EmailDispatchService::class)->sendOtpSynchronously(
            emailType: 'customer_otp',
            toAddress: $toAddress,
            toName: $customerName,
            subject: "{$otp} is your {$businessName} verification code",
            mailable: $mailable,
        );

        if (! $result['success']) {
            throw new \RuntimeException((string) ($result['error'] ?? 'Failed to send customer OTP email.'));
        }
    }

    /**
     * Explicitly activate a temporary guest browsing session.
     */
    public function startGuestSession(Request $request): JsonResponse|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            $request->session()->forget(['guest_mode', 'guest_name']);

            return $request->expectsJson()
                ? response()->json(['success' => true, 'authenticated' => true, 'guest_mode' => false])
                : back();
        }

        $request->session()->put('guest_mode', true);
        $this->cartService->resolveGuestToken($request);

        return $request->expectsJson()
            ? response()->json(['success' => true, 'authenticated' => false, 'guest_mode' => true])
            : back();
    }

    /**
     * End the temporary guest session and clear guest-specific cart, wishlist, and status.
     */
    public function endGuestSession(Request $request): JsonResponse|RedirectResponse
    {
        $this->cartService->clearGuestSessionData($request);
        $request->session()->forget(['guest_mode', 'guest_name']);

        return $request->expectsJson()
            ? response()->json(['success' => true, 'guest_mode' => false])
            : back()->with('success', 'Guest session ended.');
    }

    /**
     * Customer Logout.
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $this->cartService->clearGuestSessionData($request);
        $request->session()->forget(['checkout_orders', 'guest_mode', 'guest_name']);
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'You have been signed out.');
    }

    /**
     * Redirect customer to Google OAuth authorization URL.
     */
    public function redirectToGoogle(Request $request)
    {
        $clientId = Setting::get('google_client_id') ?: config('services.google.client_id');
        $redirectUri = route('auth.google.callback');

        if (empty($clientId)) {
            // If Google credentials are not yet configured in production, provide a graceful message
            return redirect()->route('customer.login')->with('error', 'Google Sign-In is being configured. Please use email login or continue as guest.');
        }

        $state = Str::random(40);
        session(['google_oauth_state' => $state]);

        $source = (string) $request->query('source', '');
        $requestedRedirect = $this->sanitizeRedirectTarget((string) $request->query('redirect', ''), $request);
        $refererTarget = $this->sanitizeRedirectTarget((string) $request->headers->get('referer', ''), $request);

        $targetRedirect = route('home');
        $intendedUrl = (string) $request->session()->get('url.intended', '');
        $intendedPath = (string) parse_url($intendedUrl, PHP_URL_PATH);

        if ($source === 'checkout' || ($requestedRedirect && str_starts_with((string) parse_url($requestedRedirect, PHP_URL_PATH), '/checkout'))) {
            $targetRedirect = $requestedRedirect ?: ($refererTarget ?: route('checkout.index'));
        } elseif ($source === '' && $refererTarget && str_starts_with((string) parse_url($refererTarget, PHP_URL_PATH), '/checkout')) {
            $targetRedirect = $refererTarget;
        } elseif (str_starts_with($intendedPath, '/account')) {
            $targetRedirect = $intendedUrl;
        } elseif ($source === 'navbar' || $source === 'modal') {
            if (str_starts_with($intendedPath, '/checkout')) {
                $request->session()->forget('url.intended');
            }
            $targetRedirect = $requestedRedirect ?: ($refererTarget ?: route('home'));
        } elseif ($source === 'login') {
            if (str_starts_with($intendedPath, '/checkout')) {
                $request->session()->forget('url.intended');
            }
            $targetRedirect = route('account.orders');
        } elseif ($refererTarget) {
            $targetRedirect = $refererTarget;
        }

        session(['google_oauth_redirect' => $targetRedirect]);

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'online',
        ]);

        return redirect('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    /**
     * Handle Google OAuth callback.
     */
    public function handleGoogleCallback(Request $request): RedirectResponse
    {
        $code = (string) $request->input('code', '');
        $state = (string) $request->input('state', '');
        $savedState = (string) session('google_oauth_state', '');

        if ($code === '' || $state === '' || $savedState === '' || ! hash_equals($savedState, $state)) {
            return redirect()->route('customer.login')
                ->with('error', 'Google authentication was cancelled or could not be verified.');
        }

        $clientId = Setting::get('google_client_id') ?: config('services.google.client_id');
        $clientSecret = Setting::get('google_client_secret') ?: config('services.google.client_secret');
        $redirectUri = route('auth.google.callback');

        try {
            // Exchange code for Google Access Token
            $tokenResponse = Http::asForm()->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);

            if (! $tokenResponse->successful()) {
                Log::error('Google token exchange error: '.$tokenResponse->body());

                return redirect()->route('customer.login')->with('error', 'Failed to retrieve access token from Google.');
            }

            $accessToken = $tokenResponse->json('access_token');

            // Fetch customer profile from Google UserInfo endpoint
            $userResponse = Http::withToken($accessToken)->get('https://www.googleapis.com/oauth2/v3/userinfo');

            if (! $userResponse->successful()) {
                return redirect()->route('customer.login')->with('error', 'Failed to retrieve Google profile information.');
            }

            $googleUser = $userResponse->json();
            $googleId = $googleUser['sub'] ?? null;
            $email = strtolower(trim($googleUser['email'] ?? ''));
            $name = $googleUser['name'] ?? 'Google Customer';
            $avatar = $googleUser['picture'] ?? null;

            if (! $email) {
                return redirect()->route('customer.login')->with('error', 'No email returned by Google.');
            }

            // Find existing user by Google ID or by Email
            $user = User::where('google_id', $googleId)->orWhere('email', $email)->first();

            if ($user) {
                if (! $user->isCustomer()) {
                    return redirect()->route('customer.login')
                        ->with('error', 'Please use the administration portal to sign in.');
                }

                // Link Google ID if not already linked
                $user->update([
                    'google_id' => $googleId,
                    'avatar' => $avatar ?: $user->avatar,
                    'last_login_at' => Carbon::now(),
                    'customer_type' => 'google',
                ]);
            } else {
                // Create new Google customer account
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'google_id' => $googleId,
                    'avatar' => $avatar,
                    'password' => Hash::make(Str::random(32)),
                    'role' => UserRole::Customer,
                    'customer_type' => 'google',
                    'last_login_at' => Carbon::now(),
                ]);
            }

            Auth::guard('web')->login($user, true);
            $request->session()->regenerate();
            $request->session()->forget(['guest_mode', 'guest_name']);

            // Sync with Customer Leads CRM
            $this->leadService->recordLeadFromUser($user, 'google');

            // Merge guest cart with customer account (preserving checkout session data)
            $guestToken = $this->cartService->resolveGuestToken($request);
            $this->cartService->mergeGuestCartToUser($guestToken, $user);
            $this->cartService->rotateGuestToken($request);

            $redirectTarget = (string) $request->session()->pull('google_oauth_redirect', '');
            $request->session()->forget('google_oauth_state');

            if ($redirectTarget !== '') {
                $request->session()->forget('url.intended');

                return redirect($redirectTarget)
                    ->with('success', "Signed in with Google as {$user->name}.");
            }

            return redirect()->intended(route('account.orders'))
                ->with('success', "Signed in with Google as {$user->name}.");
        } catch (\Throwable $e) {
            Log::error('Google OAuth exception: '.$e->getMessage());

            return redirect()->route('customer.login')->with('error', 'Unable to complete Google sign-in right now. Please try again.');
        }
    }

    /**
     * Validate a redirect URL so only safe same-origin storefront paths are accepted.
     */
    protected function sanitizeRedirectTarget(string $rawUrl, Request $request): ?string
    {
        $trimmed = trim($rawUrl);
        if ($trimmed === '') {
            return null;
        }

        $parsed = parse_url($trimmed);
        if ($parsed === false) {
            return null;
        }

        if (isset($parsed['host']) && strcasecmp((string) $parsed['host'], (string) $request->getHost()) !== 0) {
            return null;
        }

        $path = '/'.ltrim((string) ($parsed['path'] ?? '/'), '/');
        if (str_starts_with($path, '/admin') || str_starts_with($path, '/auth/') || str_starts_with($path, '/customer/')) {
            return null;
        }

        $query = isset($parsed['query']) && $parsed['query'] !== '' ? '?'.$parsed['query'] : '';

        return $path.$query;
    }
}
