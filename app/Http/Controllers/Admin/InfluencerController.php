<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Influencer;
use App\Models\InfluencerPayment;
use App\Models\Order;
use App\Services\InfluencerCommissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InfluencerController extends Controller
{
    public function __construct(
        protected InfluencerCommissionService $commissionService
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $influencerId = $request->input('influencer_id');
        $couponId = $request->input('coupon_id');
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $influencersQuery = Influencer::with('coupon')->orderBy('id', 'desc');
        if ($search !== '') {
            $influencersQuery->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('contact_info', 'like', "%{$search}%")
                    ->orWhereHas('coupon', static fn ($cq) => $cq->where('code', 'like', "%{$search}%"));
            });
        }
        if ($influencerId) {
            $influencersQuery->where('id', (int) $influencerId);
        }
        if ($couponId) {
            $influencersQuery->where('coupon_id', (int) $couponId);
        }

        $influencers = $influencersQuery->get();
        $summaries = [];
        foreach ($influencers as $inf) {
            $summaries[$inf->id] = $this->commissionService->getInfluencerSummary($inf, $fromDate, $toDate);
        }

        // Backfill/sync any paid orders with influencer coupons that haven't been recorded yet
        $couponIds = Influencer::whereNotNull('coupon_id')->pluck('coupon_id');
        $usageOrdersQuery = Order::query()
            ->with('coupon.influencer')
            ->whereIn('coupon_id', $couponIds)
            ->orderBy('created_at', 'desc');

        if ($couponId) {
            $usageOrdersQuery->where('coupon_id', (int) $couponId);
        }
        if ($influencerId) {
            $infCouponId = Influencer::where('id', (int) $influencerId)->value('coupon_id');
            $usageOrdersQuery->where('coupon_id', $infCouponId ?: 0);
        }
        if ($fromDate) {
            $usageOrdersQuery->whereDate('created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $usageOrdersQuery->whereDate('created_at', '<=', $toDate);
        }
        if ($search !== '') {
            $usageOrdersQuery->where(function ($q) use ($search): void {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('coupon_code', 'like', "%{$search}%");
            });
        }

        $usageHistory = $usageOrdersQuery->paginate(20, ['*'], 'usage_page')->withQueryString();

        $paymentsQuery = InfluencerPayment::with('influencer')->orderBy('payment_date', 'desc')->orderBy('id', 'desc');
        if ($influencerId) {
            $paymentsQuery->where('influencer_id', (int) $influencerId);
        }
        if ($fromDate) {
            $paymentsQuery->whereDate('payment_date', '>=', $fromDate);
        }
        if ($toDate) {
            $paymentsQuery->whereDate('payment_date', '<=', $toDate);
        }
        $paymentHistory = $paymentsQuery->paginate(15, ['*'], 'payment_page')->withQueryString();

        $allInfluencers = Influencer::orderBy('name')->get();
        $allCoupons = Coupon::orderBy('code')->get();
        $availableCoupons = Coupon::whereDoesntHave('influencer')->orderBy('code')->get();

        return view('admin.influencers.index', [
            'influencers' => $influencers,
            'summaries' => $summaries,
            'usageHistory' => $usageHistory,
            'paymentHistory' => $paymentHistory,
            'allInfluencers' => $allInfluencers,
            'allCoupons' => $allCoupons,
            'availableCoupons' => $availableCoupons,
            'filters' => [
                'search' => $search,
                'influencer_id' => $influencerId,
                'coupon_id' => $couponId,
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_info' => ['nullable', 'string', 'max:255'],
            'coupon_id' => ['required', 'exists:coupons,id', Rule::unique('influencers', 'coupon_id')],
            'commission_type' => ['required', 'in:percentage,fixed'],
            'commission_rate' => ['required', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
        ], [
            'coupon_id.unique' => 'This offer code is already assigned to another influencer.',
        ]);

        if ($validated['commission_type'] === 'percentage' && $validated['commission_rate'] > 100) {
            return back()->withErrors(['commission_rate' => 'Percentage commission cannot exceed 100%.'])->withInput();
        }

        $influencer = Influencer::create([
            'name' => trim($validated['name']),
            'contact_info' => ! empty($validated['contact_info']) ? trim($validated['contact_info']) : null,
            'coupon_id' => (int) $validated['coupon_id'],
            'commission_type' => $validated['commission_type'],
            'commission_rate' => round((float) $validated['commission_rate'], 2),
            'is_active' => $request->boolean('is_active', true),
        ]);

        // Attribute any existing paid orders for this coupon
        Order::where('coupon_id', $influencer->coupon_id)
            ->where('payment_status', 'paid')
            ->each(fn (Order $order) => $this->commissionService->syncOrderStatus($order));

        return redirect()->route('admin.influencers.index')
            ->with('success', "Influencer '{$influencer->name}' added successfully.");
    }

    public function update(Request $request, Influencer $influencer): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_info' => ['nullable', 'string', 'max:255'],
            'coupon_id' => ['required', 'exists:coupons,id', Rule::unique('influencers', 'coupon_id')->ignore($influencer->id)],
            'commission_type' => ['required', 'in:percentage,fixed'],
            'commission_rate' => ['required', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        if ($validated['commission_type'] === 'percentage' && $validated['commission_rate'] > 100) {
            return back()->withErrors(['commission_rate' => 'Percentage commission cannot exceed 100%.'])->withInput();
        }

        $influencer->update([
            'name' => trim($validated['name']),
            'contact_info' => ! empty($validated['contact_info']) ? trim($validated['contact_info']) : null,
            'coupon_id' => (int) $validated['coupon_id'],
            'commission_type' => $validated['commission_type'],
            'commission_rate' => round((float) $validated['commission_rate'], 2),
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.influencers.index')
            ->with('success', "Influencer '{$influencer->name}' updated.");
    }

    public function storePayment(Request $request, Influencer $influencer): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'max:50'],
            'transaction_reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($influencer, $validated): void {
            InfluencerPayment::create([
                'influencer_id' => $influencer->id,
                'amount' => round((float) $validated['amount'], 2),
                'payment_date' => $validated['payment_date'],
                'payment_method' => trim($validated['payment_method']),
                'transaction_reference' => ! empty($validated['transaction_reference']) ? trim($validated['transaction_reference']) : null,
                'notes' => ! empty($validated['notes']) ? trim($validated['notes']) : null,
                'created_by' => auth()->id(),
            ]);
        });

        return redirect()->route('admin.influencers.index')
            ->with('success', 'Commission payment of ₹'.number_format((float) $validated['amount'], 2)." recorded for {$influencer->name}.");
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');
        $influencers = Influencer::with('coupon')->orderBy('name')->get();

        $filename = 'influencer-commission-report-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($influencers, $fromDate, $toDate): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, [
                'Influencer',
                'Contact',
                'Offer Code',
                'Commission Rule',
                'Unique Customers',
                'Total Usage',
                'Successful Orders',
                'Total Sales (INR)',
                'Total Discount (INR)',
                'Eligible Sales (INR)',
                'Total Commission (INR)',
                'Paid Commission (INR)',
                'Pending Commission (INR)',
            ]);

            foreach ($influencers as $inf) {
                $s = $this->commissionService->getInfluencerSummary($inf, $fromDate, $toDate);
                $rule = $inf->commission_type === 'fixed'
                    ? 'Fixed INR '.number_format($inf->commission_rate, 2)
                    : $inf->commission_rate.'%';

                fputcsv($out, [
                    $inf->name,
                    $inf->contact_info ?? '',
                    $inf->coupon?->code ?? '',
                    $rule,
                    $s['unique_customers'],
                    $s['total_usage_count'],
                    $s['successful_orders'],
                    number_format($s['total_sales_amount'], 2, '.', ''),
                    number_format($s['total_discount_given'], 2, '.', ''),
                    number_format($s['total_eligible_sales'], 2, '.', ''),
                    number_format($s['total_commission'], 2, '.', ''),
                    number_format($s['paid_commission'], 2, '.', ''),
                    number_format($s['pending_commission'], 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
