<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CheckWebsiteMaintenanceMode
{
    /**
     * Redirect customer-facing storefront requests to the maintenance page when enabled.
     *
     * Admin panel routes, health checks, and payment webhooks remain accessible.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldBypass($request)) {
            return $next($request);
        }

        if (! $this->isMaintenanceEnabled()) {
            return $next($request);
        }

        $title = (string) Setting::get('maintenance_title', 'We’ll Be Back Shortly');
        $message = (string) Setting::get(
            'maintenance_message',
            'Our storefront is currently undergoing scheduled maintenance to serve you better. Thank you for your patience.'
        );
        $expectedAt = (string) Setting::get('maintenance_expected_at', '');

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $message,
                'maintenance' => true,
            ], 503, ['Retry-After' => '3600']);
        }

        return response()->view('maintenance', [
            'title' => $title,
            'message' => $message,
            'expectedAt' => $expectedAt,
        ], 503, ['Retry-After' => '3600']);
    }

    /**
     * Determine whether the request targets an excluded non-customer route.
     */
    protected function shouldBypass(Request $request): bool
    {
        return $request->is('admin', 'admin/*', 'system/*', 'up', 'api/webhooks/*', 'webhooks/*');
    }

    /**
     * Safely check whether storefront maintenance mode is enabled.
     */
    protected function isMaintenanceEnabled(): bool
    {
        try {
            $value = Setting::get('maintenance_mode', '0');

            return in_array($value, ['1', 1, true, 'true', 'on'], true);
        } catch (Throwable) {
            return false;
        }
    }
}
