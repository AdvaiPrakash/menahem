<?php

namespace App\Http\Middleware;

use App\Models\VisitorSession;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class TrackWebsiteVisitor
{
    protected static ?bool $tableReady = null;

    /**
     * Handle an incoming request and record anonymized storefront visitor analytics.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldTrack($request)) {
            return $response;
        }

        try {
            if (! $this->hasVisitorTable()) {
                return $response;
            }

            $visitorToken = (string) $request->cookie('menahem_vid', '');
            $isNewCookie = false;
            if (! preg_match('/^[a-f0-9]{32,64}$/i', $visitorToken)) {
                $visitorToken = hash('sha256', Str::uuid()->toString().'|'.microtime(true));
                $isNewCookie = true;
            }

            $sessionId = $request->hasSession() ? $request->session()->getId() : '';
            if ($sessionId === '') {
                $sessionId = substr($visitorToken, 0, 32);
            }

            $ip = (string) ($request->ip() ?? '0.0.0.0');
            $appKey = (string) config('app.key', 'menahem-analytics');
            $ipHash = hash_hmac('sha256', $ip, $appKey);

            $userAgent = (string) $request->userAgent();
            $now = Carbon::now();

            $existing = VisitorSession::where('visitor_token', $visitorToken)
                ->where(function ($q) use ($sessionId, $now): void {
                    $q->where('session_id', $sessionId)
                        ->orWhere('last_seen_at', '>=', $now->copy()->subMinutes(30));
                })
                ->latest('id')
                ->first();

            if ($existing) {
                $existing->increment('visits_count');
                $existing->update(['last_seen_at' => $now]);
            } else {
                VisitorSession::create([
                    'visitor_token' => $visitorToken,
                    'session_id' => $sessionId,
                    'ip_hash' => $ipHash,
                    'country' => $this->resolveCountry($request, $ip),
                    'device_type' => $this->detectDeviceType($userAgent),
                    'browser' => $this->detectBrowser($userAgent),
                    'platform' => $this->detectPlatform($userAgent),
                    'landing_path' => Str::limit('/'.ltrim($request->path(), '/'), 250, ''),
                    'visits_count' => 1,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]);
            }

            if ($isNewCookie) {
                $response->headers->setCookie(
                    Cookie::make('menahem_vid', $visitorToken, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'Lax')
                );
            }
        } catch (\Throwable) {
            // Never impact storefront page speed or checkout if analytics tracking fails
        }

        return $response;
    }

    protected function shouldTrack(Request $request): bool
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->ajax()) {
            return false;
        }

        if ($request->is('admin', 'admin/*', 'api/*', 'up', 'build/*', 'images/*', 'fonts/*', 'audio/*', 'storage/*')) {
            return false;
        }

        return true;
    }

    protected function hasVisitorTable(): bool
    {
        if (self::$tableReady !== null) {
            return self::$tableReady;
        }

        return self::$tableReady = Schema::hasTable('visitor_sessions');
    }

    protected function resolveCountry(Request $request, string $ip): string
    {
        $code = strtoupper(trim((string) ($request->header('CF-IPCountry') ?: $request->header('X-Country-Code') ?: '')));

        $map = [
            'IN' => 'India',
            'US' => 'United States',
            'GB' => 'United Kingdom',
            'AE' => 'United Arab Emirates',
            'CA' => 'Canada',
            'AU' => 'Australia',
            'SG' => 'Singapore',
            'DE' => 'Germany',
            'FR' => 'France',
        ];

        if ($code !== '' && $code !== 'XX' && $code !== 'T1') {
            return $map[$code] ?? $code;
        }

        if ($ip === '127.0.0.1' || $ip === '::1') {
            return 'Local';
        }

        return 'Unknown';
    }

    protected function detectDeviceType(string $ua): string
    {
        $lower = strtolower($ua);
        if (str_contains($lower, 'ipad') || str_contains($lower, 'tablet') || (str_contains($lower, 'android') && ! str_contains($lower, 'mobile'))) {
            return 'Tablet';
        }
        if (str_contains($lower, 'mobile') || str_contains($lower, 'iphone') || str_contains($lower, 'ipod')) {
            return 'Mobile';
        }

        return 'Desktop';
    }

    protected function detectBrowser(string $ua): string
    {
        $lower = strtolower($ua);
        if (str_contains($lower, 'edg/')) {
            return 'Edge';
        }
        if (str_contains($lower, 'opr/') || str_contains($lower, 'opera')) {
            return 'Opera';
        }
        if (str_contains($lower, 'chrome/') || str_contains($lower, 'crios/')) {
            return 'Chrome';
        }
        if (str_contains($lower, 'firefox/') || str_contains($lower, 'fxios/')) {
            return 'Firefox';
        }
        if (str_contains($lower, 'safari/')) {
            return 'Safari';
        }

        return 'Other';
    }

    protected function detectPlatform(string $ua): string
    {
        $lower = strtolower($ua);
        if (str_contains($lower, 'android')) {
            return 'Android';
        }
        if (str_contains($lower, 'iphone') || str_contains($lower, 'ipad') || str_contains($lower, 'ipod')) {
            return 'iOS';
        }
        if (str_contains($lower, 'windows')) {
            return 'Windows';
        }
        if (str_contains($lower, 'mac os') || str_contains($lower, 'macintosh')) {
            return 'macOS';
        }
        if (str_contains($lower, 'linux')) {
            return 'Linux';
        }

        return 'Other';
    }
}
