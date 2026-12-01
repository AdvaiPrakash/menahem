@extends('admin.layouts.app')

@section('title', 'Website Visitor Analytics')
@section('header_title', 'Website Visitor Analytics')

@section('content')
<div class="space-y-6">
    <!-- Date Range Filter -->
    <div class="bg-white border border-neutral-200 p-4">
        <form method="GET" action="{{ route('admin.analytics.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}"
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}"
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>
            <div class="flex items-center gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Apply Range
                </button>
                <a href="{{ route('admin.analytics.index') }}"
                   class="px-3 py-2 border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider">
                    Reset
                </a>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px] lg:justify-end">
                <a href="{{ route('admin.analytics.index', ['date_from' => now()->toDateString(), 'date_to' => now()->toDateString()]) }}"
                   class="px-2.5 py-1.5 border border-neutral-300 hover:bg-neutral-100 font-semibold text-neutral-700">Today</a>
                <a href="{{ route('admin.analytics.index', ['date_from' => now()->subDays(6)->toDateString(), 'date_to' => now()->toDateString()]) }}"
                   class="px-2.5 py-1.5 border border-neutral-300 hover:bg-neutral-100 font-semibold text-neutral-700">7 Days</a>
                <a href="{{ route('admin.analytics.index', ['date_from' => now()->subDays(29)->toDateString(), 'date_to' => now()->toDateString()]) }}"
                   class="px-2.5 py-1.5 border border-neutral-300 hover:bg-neutral-100 font-semibold text-neutral-700">30 Days</a>
            </div>
        </form>
    </div>

    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Unique Visitors</p>
            <p class="text-2xl font-black text-neutral-900 mt-1">{{ number_format($kpis['unique_visitors']) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Distinct browsers</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Sessions</p>
            <p class="text-2xl font-black text-neutral-900 mt-1">{{ number_format($kpis['total_sessions']) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Active visit sessions</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Page Visits</p>
            <p class="text-2xl font-black text-emerald-700 mt-1">{{ number_format($kpis['total_visits']) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Across selected period</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Registered Accounts</p>
            <p class="text-2xl font-black text-neutral-900 mt-1">{{ number_format($kpis['total_customers']) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">All-time customers</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4 col-span-2 lg:col-span-1">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">New Registrations</p>
            <p class="text-2xl font-black text-neutral-900 mt-1">{{ number_format($kpis['new_registrations']) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">In selected range</p>
        </div>
    </div>

    <!-- Charts Row: Daily Visitor & Registration Trends + Device Type Doughnut -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Daily Activity Bar & Trend Chart -->
        <div class="lg:col-span-8 bg-white border border-neutral-200 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-neutral-200">
                <div>
                    <h2 class="text-sm font-bold uppercase tracking-wider text-neutral-800">Visitor Activity &amp; Registrations</h2>
                    <p class="text-[11px] text-neutral-500 mt-0.5">Daily page visits, unique visitors, and new customer sign-ups</p>
                </div>
                <div class="flex items-center gap-3 text-[11px] font-semibold">
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 bg-neutral-900 inline-block"></span> Visits</span>
                    <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 bg-emerald-600 inline-block"></span> Registrations</span>
                </div>
            </div>

            @php
                $maxVisits = max(1, collect($dailyTrends)->max('visits') ?? 1);
                $maxRegs = max(1, collect($dailyTrends)->max('registrations') ?? 1);
            @endphp

            <div class="mt-4 overflow-x-auto">
                <div class="min-w-[480px] h-52 flex items-end gap-1.5 pt-4 pb-2 border-b border-neutral-200">
                    @foreach($dailyTrends as $point)
                        @php
                            $visitPct = (int) round(($point['visits'] / $maxVisits) * 100);
                            $regPct = (int) round(($point['registrations'] / $maxRegs) * 100);
                        @endphp
                        <div class="flex-1 flex flex-col items-center justify-end h-full group" title="{{ $point['date'] }}: {{ $point['visits'] }} visits, {{ $point['unique_visitors'] }} unique, {{ $point['registrations'] }} sign-ups">
                            <div class="w-full flex items-end justify-center gap-0.5 h-40">
                                <div class="w-2.5 sm:w-3 bg-neutral-900 transition-all" style="height: {{ max(2, $visitPct) }}%"></div>
                                <div class="w-1.5 sm:w-2 bg-emerald-600 transition-all" style="height: {{ $point['registrations'] > 0 ? max(6, $regPct) : 0 }}%"></div>
                            </div>
                            <span class="text-[9px] text-neutral-500 mt-1.5 truncate max-w-full">{{ $point['date'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Device Type Doughnut Breakdown -->
        <div class="lg:col-span-4 bg-white border border-neutral-200 p-5 flex flex-col justify-between">
            <div class="pb-3 border-b border-neutral-200">
                <h2 class="text-sm font-bold uppercase tracking-wider text-neutral-800">Device Type</h2>
                <p class="text-[11px] text-neutral-500 mt-0.5">Sessions by Desktop, Mobile &amp; Tablet</p>
            </div>

            @php
                $totalDev = max(1, array_sum($deviceCounts));
                $desktopPct = round(($deviceCounts['Desktop'] / $totalDev) * 100, 1);
                $mobilePct = round(($deviceCounts['Mobile'] / $totalDev) * 100, 1);
                $tabletPct = round(($deviceCounts['Tablet'] / $totalDev) * 100, 1);
                $c1 = $desktopPct;
                $c2 = $desktopPct + $mobilePct;
            @endphp

            <div class="my-5 flex items-center justify-center">
                <div class="relative w-36 h-36 rounded-full flex items-center justify-center"
                     style="background: conic-gradient(#171717 0% {{ $c1 }}%, #059669 {{ $c1 }}% {{ $c2 }}%, #d97706 {{ $c2 }}% 100%);">
                    <div class="w-22 h-22 rounded-full bg-white flex flex-col items-center justify-center text-center">
                        <span class="text-lg font-black text-neutral-900">{{ $kpis['total_sessions'] }}</span>
                        <span class="text-[9px] uppercase tracking-wider text-neutral-500 font-bold">Sessions</span>
                    </div>
                </div>
            </div>

            <div class="space-y-2 text-xs">
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-2 font-semibold text-neutral-700"><span class="w-2.5 h-2.5 bg-neutral-900 inline-block"></span> Desktop</span>
                    <span class="font-bold text-neutral-900">{{ $deviceCounts['Desktop'] }} ({{ $desktopPct }}%)</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-2 font-semibold text-neutral-700"><span class="w-2.5 h-2.5 bg-emerald-600 inline-block"></span> Mobile</span>
                    <span class="font-bold text-neutral-900">{{ $deviceCounts['Mobile'] }} ({{ $mobilePct }}%)</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="inline-flex items-center gap-2 font-semibold text-neutral-700"><span class="w-2.5 h-2.5 bg-amber-600 inline-block"></span> Tablet</span>
                    <span class="font-bold text-neutral-900">{{ $deviceCounts['Tablet'] }} ({{ $tabletPct }}%)</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Breakdowns Row: Browser, Platform, Country, and Anonymized IP Frequency -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Browsers & Platforms -->
        <div class="bg-white border border-neutral-200 p-5 space-y-5">
            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-800 pb-2 border-b border-neutral-200">Browsers</h3>
                <div class="mt-3 space-y-2 text-xs">
                    @forelse($browserBreakdown as $row)
                        @php $pct = $kpis['total_sessions'] > 0 ? round(($row['count'] / $kpis['total_sessions']) * 100) : 0; @endphp
                        <div>
                            <div class="flex justify-between mb-1">
                                <span class="font-semibold text-neutral-700">{{ $row['label'] }}</span>
                                <span class="font-bold text-neutral-900">{{ $row['count'] }} ({{ $pct }}%)</span>
                            </div>
                            <div class="w-full h-1.5 bg-neutral-100">
                                <div class="h-1.5 bg-neutral-800" style="width: {{ $pct }}%"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-neutral-400 text-xs">No browser data in this range.</p>
                    @endforelse
                </div>
            </div>

            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-800 pb-2 border-b border-neutral-200">Platforms</h3>
                <div class="mt-3 space-y-2 text-xs">
                    @forelse($platformBreakdown as $row)
                        @php $pct = $kpis['total_sessions'] > 0 ? round(($row['count'] / $kpis['total_sessions']) * 100) : 0; @endphp
                        <div class="flex justify-between">
                            <span class="font-semibold text-neutral-700">{{ $row['label'] }}</span>
                            <span class="font-bold text-neutral-900">{{ $row['count'] }} ({{ $pct }}%)</span>
                        </div>
                    @empty
                        <p class="text-neutral-400 text-xs">No platform data in this range.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Visitor Countries -->
        <div class="bg-white border border-neutral-200 p-5">
            <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-800 pb-2 border-b border-neutral-200">Visitor Countries</h3>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-[10px] uppercase text-neutral-500 border-b border-neutral-200">
                        <tr>
                            <th class="py-2">Country</th>
                            <th class="py-2 text-right">Sessions</th>
                            <th class="py-2 text-right">Visits</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-100">
                        @forelse($countryBreakdown as $row)
                            <tr>
                                <td class="py-2 font-semibold text-neutral-900">{{ $row['country'] }}</td>
                                <td class="py-2 text-right text-neutral-700">{{ $row['sessions'] }}</td>
                                <td class="py-2 text-right font-bold text-neutral-900">{{ $row['visits'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="py-6 text-center text-neutral-400">No country data recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Privacy-Conscious Anonymized IP Visit Frequency -->
        <div class="bg-white border border-neutral-200 p-5">
            <div class="pb-2 border-b border-neutral-200">
                <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-800">Visits per Anonymized IP</h3>
                <p class="text-[10px] text-neutral-500 mt-0.5">Hashed identifiers only — full IP addresses are never exposed</p>
            </div>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="text-[10px] uppercase text-neutral-500 border-b border-neutral-200">
                        <tr>
                            <th class="py-2">Visitor IP Hash</th>
                            <th class="py-2 text-right">Sessions</th>
                            <th class="py-2 text-right">Visits</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-100">
                        @forelse($ipActivity as $row)
                            <tr>
                                <td class="py-2 font-mono font-semibold text-neutral-900">{{ $row['anonymized_id'] }}</td>
                                <td class="py-2 text-right text-neutral-700">{{ $row['sessions'] }}</td>
                                <td class="py-2 text-right font-bold text-neutral-900">{{ $row['visits'] }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="py-6 text-center text-neutral-400">No visitor activity recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
