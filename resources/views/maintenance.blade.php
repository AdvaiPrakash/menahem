<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title ?? 'Maintenance Mode' }} · Menahem</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#FBFBF9] text-[#2B3326] flex flex-col items-center justify-center p-6 antialiased">
    @if(!empty($isPreview))
        <div class="fixed top-0 inset-x-0 bg-amber-100 border-b border-amber-300 text-amber-950 text-xs font-semibold text-center py-2 px-4 z-50">
            Admin Preview Mode — This is how the customer-facing storefront appears when Maintenance Mode is enabled.
        </div>
    @endif

    <main class="max-w-lg w-full bg-white rounded-2xl border border-neutral-200 shadow-sm p-8 sm:p-10 text-center space-y-6">
        <div class="flex flex-col items-center gap-3">
            <img src="{{ asset('images/logo.png') }}" alt="Menahem" class="w-12 h-12 object-contain">
            <span class="text-xs font-bold uppercase tracking-[0.25em] text-[#74826B]">
                Menahem · Scheduled Maintenance
            </span>
        </div>

        <div class="w-12 h-px bg-neutral-200 mx-auto"></div>

        <div class="space-y-3">
            <h1 class="text-2xl sm:text-3xl font-serif font-bold text-[#2B3326] tracking-tight">
                {{ $title ?? 'We’ll Be Back Shortly' }}
            </h1>
            <p class="text-sm leading-relaxed text-[#5C6654]">
                {{ $message ?? 'Our storefront is currently undergoing scheduled maintenance to serve you better. Thank you for your patience.' }}
            </p>
        </div>

        @if(!empty($expectedAt))
            <div class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#F4F5F0] border border-[#E2E5DC] text-xs font-medium text-[#384230]">
                <svg class="w-4 h-4 shrink-0 text-[#5C6654]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>{{ $expectedAt }}</span>
            </div>
        @endif

        <div class="pt-4 border-t border-neutral-100 space-y-2">
            <p class="text-xs text-neutral-500">
                Need urgent assistance with an existing order?
            </p>
            <a href="mailto:{{ \App\Models\Setting::get('seller_email', 'info@menahem.co.in') }}"
               class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-[#384230] hover:bg-[#2C3424] text-white text-xs font-bold uppercase tracking-wider transition-colors">
                Contact Support
            </a>
        </div>
    </main>
</body>
</html>
