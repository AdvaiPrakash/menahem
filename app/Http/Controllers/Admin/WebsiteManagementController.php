<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebsiteManagementController extends Controller
{
    public const DEFAULT_TITLE = 'We’ll Be Back Shortly';

    public const DEFAULT_MESSAGE = 'Our storefront is currently undergoing scheduled maintenance to serve you better. Thank you for your patience.';

    /**
     * Display the Website Maintenance Mode management page.
     */
    public function maintenance(): View
    {
        return view('admin.website.maintenance', [
            'maintenanceMode' => $this->isMaintenanceEnabled(),
            'maintenanceTitle' => (string) Setting::get('maintenance_title', self::DEFAULT_TITLE),
            'maintenanceMessage' => (string) Setting::get('maintenance_message', self::DEFAULT_MESSAGE),
            'maintenanceExpectedAt' => (string) Setting::get('maintenance_expected_at', ''),
        ]);
    }

    /**
     * Toggle or update customer-side website maintenance mode settings.
     */
    public function updateMaintenance(Request $request): RedirectResponse
    {
        if ($request->boolean('toggle_only')) {
            $nextState = $this->isMaintenanceEnabled() ? '0' : '1';
            Setting::set('maintenance_mode', $nextState, 'website');

            $statusMessage = $nextState === '1'
                ? 'Customer-side website is now in Maintenance Mode. The Admin Panel remains accessible.'
                : 'Maintenance Mode disabled. Customer-side website is now live.';

            return redirect()->route('admin.website.maintenance')
                ->with('success', $statusMessage);
        }

        $validated = $request->validate([
            'maintenance_mode' => ['required', 'in:0,1'],
            'maintenance_title' => ['required', 'string', 'max:150'],
            'maintenance_message' => ['required', 'string', 'max:1000'],
            'maintenance_expected_at' => ['nullable', 'string', 'max:150'],
        ]);

        Setting::set('maintenance_mode', $validated['maintenance_mode'], 'website');
        Setting::set('maintenance_title', trim($validated['maintenance_title']), 'website');
        Setting::set('maintenance_message', trim($validated['maintenance_message']), 'website');
        Setting::set('maintenance_expected_at', trim((string) ($validated['maintenance_expected_at'] ?? '')), 'website');

        $statusMessage = $validated['maintenance_mode'] === '1'
            ? 'Maintenance Mode settings saved. Customer-side website is currently offline for maintenance.'
            : 'Maintenance Mode settings saved. Customer-side website is live.';

        return redirect()->route('admin.website.maintenance')
            ->with('success', $statusMessage);
    }

    /**
     * Preview the customer-side maintenance page from the admin panel.
     */
    public function previewMaintenance(): View
    {
        return view('maintenance', [
            'title' => (string) Setting::get('maintenance_title', self::DEFAULT_TITLE),
            'message' => (string) Setting::get('maintenance_message', self::DEFAULT_MESSAGE),
            'expectedAt' => (string) Setting::get('maintenance_expected_at', ''),
            'isPreview' => true,
        ]);
    }

    /**
     * Determine whether maintenance mode is currently enabled.
     */
    protected function isMaintenanceEnabled(): bool
    {
        $value = Setting::get('maintenance_mode', '0');

        return in_array($value, ['1', 1, true, 'true', 'on'], true);
    }
}
