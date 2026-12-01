<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VisitorSession;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    /**
     * Display the Website Visitor Analytics dashboard.
     */
    public function index(Request $request): View
    {
        $dateFromInput = trim((string) $request->input('date_from', ''));
        $dateToInput = trim((string) $request->input('date_to', ''));

        $endDate = $dateToInput !== '' ? Carbon::parse($dateToInput)->endOfDay() : Carbon::now()->endOfDay();
        $startDate = $dateFromInput !== '' ? Carbon::parse($dateFromInput)->startOfDay() : $endDate->copy()->subDays(29)->startOfDay();

        if ($startDate->greaterThan($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        $totalRegisteredCustomers = User::where('role', UserRole::Customer)->count();
        $newRegistrations = User::where('role', UserRole::Customer)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->count();

        $sessions = Schema::hasTable('visitor_sessions')
            ? VisitorSession::whereBetween('first_seen_at', [$startDate, $endDate])->get()
            : collect();

        $totalSessions = $sessions->count();
        $totalVisits = (int) $sessions->sum('visits_count');
        $uniqueVisitors = $sessions->pluck('visitor_token')->unique()->count();

        // Build daily trend series (cap display to at most 31 buckets for readability)
        $periodDays = max(1, $startDate->copy()->startOfDay()->diffInDays($endDate->copy()->startOfDay()) + 1);
        $trendStart = $periodDays > 31 ? $endDate->copy()->subDays(30)->startOfDay() : $startDate->copy()->startOfDay();
        $period = CarbonPeriod::create($trendStart, $endDate->copy()->startOfDay());

        $registrationsByDate = User::where('role', UserRole::Customer)
            ->whereBetween('created_at', [$trendStart, $endDate])
            ->get(['created_at'])
            ->groupBy(static fn (User $u): string => $u->created_at->format('Y-m-d'));

        $sessionsByDate = $sessions->groupBy(
            static fn (VisitorSession $s): string => ($s->first_seen_at ?? $s->created_at)->format('Y-m-d')
        );

        $dailyTrends = [];
        foreach ($period as $day) {
            $key = $day->format('Y-m-d');
            $daySessions = $sessionsByDate->get($key, collect());
            $dailyTrends[] = [
                'date' => $day->format('d M'),
                'visits' => (int) $daySessions->sum('visits_count'),
                'sessions' => $daySessions->count(),
                'unique_visitors' => $daySessions->pluck('visitor_token')->unique()->count(),
                'registrations' => $registrationsByDate->get($key, collect())->count(),
            ];
        }

        $deviceCounts = [
            'Desktop' => $sessions->where('device_type', 'Desktop')->count(),
            'Mobile' => $sessions->where('device_type', 'Mobile')->count(),
            'Tablet' => $sessions->where('device_type', 'Tablet')->count(),
        ];

        $browserBreakdown = $sessions->groupBy('browser')
            ->map(static fn ($grp, $name): array => ['label' => $name ?: 'Other', 'count' => $grp->count()])
            ->sortByDesc('count')
            ->values();

        $platformBreakdown = $sessions->groupBy('platform')
            ->map(static fn ($grp, $name): array => ['label' => $name ?: 'Other', 'count' => $grp->count()])
            ->sortByDesc('count')
            ->values();

        $countryBreakdown = $sessions->groupBy('country')
            ->map(static fn ($grp, $name): array => [
                'country' => $name ?: 'Unknown',
                'sessions' => $grp->count(),
                'visits' => (int) $grp->sum('visits_count'),
            ])
            ->sortByDesc('visits')
            ->take(10)
            ->values();

        $ipActivity = $sessions->groupBy('ip_hash')
            ->map(static fn ($grp, $hash): array => [
                'anonymized_id' => 'IP #'.strtoupper(substr((string) $hash, 0, 8)),
                'sessions' => $grp->count(),
                'visits' => (int) $grp->sum('visits_count'),
                'country' => (string) ($grp->first()->country ?? 'Unknown'),
                'device' => (string) ($grp->first()->device_type ?? 'Desktop'),
            ])
            ->sortByDesc('visits')
            ->take(10)
            ->values();

        return view('admin.analytics.index', [
            'filters' => [
                'date_from' => $startDate->toDateString(),
                'date_to' => $endDate->toDateString(),
            ],
            'kpis' => [
                'unique_visitors' => $uniqueVisitors,
                'total_sessions' => $totalSessions,
                'total_visits' => $totalVisits,
                'total_customers' => $totalRegisteredCustomers,
                'new_registrations' => $newRegistrations,
            ],
            'dailyTrends' => $dailyTrends,
            'deviceCounts' => $deviceCounts,
            'browserBreakdown' => $browserBreakdown,
            'platformBreakdown' => $platformBreakdown,
            'countryBreakdown' => $countryBreakdown,
            'ipActivity' => $ipActivity,
        ]);
    }
}
