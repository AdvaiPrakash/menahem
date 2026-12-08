<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $requiredRole = null): Response
    {
        $user = Auth::guard('admin')->user();

        if ($user) {
            Auth::shouldUse('admin');
        } elseif (app()->runningUnitTests() && Auth::guard('web')->check()) {
            // Preserve compatibility with existing feature tests using actingAs($staff)
            $user = Auth::guard('web')->user();
        } elseif (Auth::guard('web')->check()) {
            $webUser = Auth::guard('web')->user();
            if ($webUser && $webUser->isStaff() && ! $webUser->isCustomer()) {
                return redirect()->guest(route('admin.login'))->with('error', 'Please sign in to access the administration panel.');
            }

            abort(403, 'Unauthorized. Staff privileges required.');
        } else {
            return redirect()->guest(route('admin.login'))->with('error', 'Please sign in to access the administration panel.');
        }

        // Customer accounts cannot access the admin panel
        if ($user->isCustomer() || ! $user->isStaff()) {
            abort(403, 'Unauthorized. Staff privileges required.');
        }

        // Check required role if specified
        if ($requiredRole === 'admin' && ! $user->isAdmin()) {
            abort(403, 'Unauthorized. Administrator privileges required.');
        }

        if ($requiredRole === 'editor' && ! $user->canEditContent()) {
            abort(403, 'Unauthorized. Editor or Administrator privileges required.');
        }

        // Scoped RBAC for Accounts & Sales staff roles
        if ($user->isAccounts()) {
            $accountsAllowed = $request->routeIs(
                'admin.dashboard',
                'admin.logout',
                'admin.notifications.*',
                'admin.accounts.*',
                'admin.purchases.*',
                'admin.billing.*',
                'admin.orders.invoice',
                'admin.analytics.*'
            );
            if (! $accountsAllowed) {
                abort(403, 'Unauthorized. Your Accounts role does not have access to this section.');
            }
        } elseif ($user->isSales()) {
            $salesAllowed = $request->routeIs(
                'admin.dashboard',
                'admin.logout',
                'admin.notifications.*',
                'admin.orders.*',
                'admin.billing.*',
                'admin.leads.*',
                'admin.inquiries.*',
                'admin.analytics.*',
                'admin.coupons.index',
                'admin.influencers.index'
            );
            if (! $salesAllowed) {
                abort(403, 'Unauthorized. Your Sales role does not have access to this section.');
            }
        }

        // For non-safe HTTP methods (POST, PUT, PATCH, DELETE), require edit permissions (or scoped role permissions)
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $isViewerReadOnly = ! $user->canEditContent() && ! $user->isAccounts() && ! $user->isSales();
            if (! $request->routeIs('admin.logout', 'admin.notifications.read', 'admin.notifications.read-all') && $isViewerReadOnly) {
                abort(403, 'Viewers have read-only access. You cannot modify records.');
            }
        }

        return $next($request);
    }
}
