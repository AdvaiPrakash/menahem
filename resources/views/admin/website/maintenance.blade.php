@extends('admin.layouts.app')

@section('title', 'Maintenance Mode · Website Management')
@section('header_title', 'Website Maintenance Mode')

@section('header_actions')
    <a href="{{ route('admin.website.maintenance.preview') }}"
       target="_blank"
       class="inline-flex items-center gap-2 px-3 py-1.5 text-[11px] font-bold uppercase tracking-wider text-neutral-700 hover:text-neutral-900 bg-white hover:bg-neutral-100 border border-neutral-300 transition-colors">
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
        <span>Preview Page</span>
    </a>
@endsection

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <!-- Quick Status & One-Click Toggle Card -->
    <div class="bg-white border {{ $maintenanceMode ? 'border-amber-400' : 'border-neutral-200' }} p-6 sm:p-7">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div class="space-y-1.5">
                <div class="flex items-center gap-2.5">
                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider border {{ $maintenanceMode ? 'bg-amber-100 text-amber-900 border-amber-300' : 'bg-emerald-100 text-emerald-900 border-emerald-300' }}">
                        {{ $maintenanceMode ? 'MAINTENANCE MODE ACTIVE' : 'STOREFRONT LIVE' }}
                    </span>
                    <span class="text-[11px] font-medium text-neutral-500 uppercase tracking-wider">Customer-Side Website Only</span>
                </div>
                <h2 class="text-sm font-bold text-neutral-900 uppercase tracking-wide">
                    {{ $maintenanceMode ? 'Customer Storefront is Currently Offline' : 'Customer Storefront is Online & Accepting Visitors' }}
                </h2>
                <p class="text-xs text-neutral-600 max-w-2xl">
                    @if($maintenanceMode)
                        Visitors accessing the main customer website (home, products, categories, cart, checkout, and customer account) are shown the Maintenance Mode page with HTTP 503 status. The Admin Panel remains fully accessible.
                    @else
                        All customer-facing storefront pages are currently live. Enable Maintenance Mode to temporarily show a maintenance notice to customers while keeping the Admin Panel accessible.
                    @endif
                </p>
            </div>

            <form action="{{ route('admin.website.maintenance.update') }}" method="POST" class="shrink-0">
                @csrf
                <input type="hidden" name="toggle_only" value="1">
                <button type="submit"
                        class="w-full sm:w-auto px-5 py-2.5 text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer border {{ $maintenanceMode ? 'bg-emerald-700 hover:bg-emerald-800 text-white border-emerald-800' : 'bg-amber-500 hover:bg-amber-600 text-neutral-950 border-amber-600' }}">
                    {{ $maintenanceMode ? 'Disable Maintenance Mode' : 'Enable Maintenance Mode' }}
                </button>
            </form>
        </div>
    </div>

    <!-- Detailed Maintenance Page Settings Form -->
    <form action="{{ route('admin.website.maintenance.update') }}" method="POST" class="bg-white border border-neutral-200 p-6 sm:p-7 space-y-5">
        @csrf

        <div class="pb-4 border-b border-neutral-200">
            <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-900">
                Maintenance Page Configuration
            </h3>
            <p class="text-[11px] text-neutral-500 mt-0.5">
                Customize the heading, message, and expected return note displayed to customers while Maintenance Mode is active.
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4">
            <div>
                <label for="maintenance_mode" class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Customer Website Status <span class="text-rose-600">*</span>
                </label>
                <select id="maintenance_mode"
                        name="maintenance_mode"
                        class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
                    <option value="0" {{ ! $maintenanceMode ? 'selected' : '' }}>Live (Online for Customers)</option>
                    <option value="1" {{ $maintenanceMode ? 'selected' : '' }}>Maintenance Mode (Offline for Customers · Admin Still Accessible)</option>
                </select>
            </div>

            <div>
                <label for="maintenance_title" class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Maintenance Page Heading <span class="text-rose-600">*</span>
                </label>
                <input type="text"
                       id="maintenance_title"
                       name="maintenance_title"
                       value="{{ old('maintenance_title', $maintenanceTitle) }}"
                       required
                       maxlength="150"
                       class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div>
                <label for="maintenance_message" class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Customer Message <span class="text-rose-600">*</span>
                </label>
                <textarea id="maintenance_message"
                          name="maintenance_message"
                          rows="4"
                          required
                          maxlength="1000"
                          class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">{{ old('maintenance_message', $maintenanceMessage) }}</textarea>
            </div>

            <div>
                <label for="maintenance_expected_at" class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Estimated Return Note (Optional)
                </label>
                <input type="text"
                       id="maintenance_expected_at"
                       name="maintenance_expected_at"
                       value="{{ old('maintenance_expected_at', $maintenanceExpectedAt) }}"
                       placeholder="e.g., Expected back today at 6:00 PM IST"
                       maxlength="150"
                       class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
            </div>
        </div>

        <div class="pt-4 border-t border-neutral-200 flex items-center justify-between gap-3">
            <p class="text-[11px] text-neutral-500">
                Note: Admin routes (<span class="font-mono text-neutral-700">/admin/*</span>) and payment webhooks are never blocked by Maintenance Mode.
            </p>
            <button type="submit"
                    class="px-5 py-2.5 bg-neutral-900 hover:bg-neutral-800 text-white text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer shrink-0">
                Save Settings
            </button>
        </div>
    </form>
</div>
@endsection
