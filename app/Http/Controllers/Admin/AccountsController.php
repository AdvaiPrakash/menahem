<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Purchase;
use App\Models\RazorpayTransaction;
use App\Services\OrderEmailService;
use App\Services\RazorpayAccountingService;
use App\Services\StockService;
use App\Support\SimpleXlsxExporter;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountsController extends Controller
{
    public function __construct(
        protected StockService $stockService,
        protected OrderEmailService $orderEmailService
    ) {}

    /**
     * Display the Accounts ledger with date, status, and payment method filters.
     */
    public function index(Request $request): View
    {
        $query = $this->buildFilteredQuery($request);

        $orders = (clone $query)
            ->with(['items', 'invoice'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $summary = $this->computeSummary(clone $query);

        return view('admin.accounts.index', [
            'orders' => $orders,
            'summary' => $summary,
            'filters' => [
                'date_from' => (string) $request->input('date_from', ''),
                'date_to' => (string) $request->input('date_to', ''),
                'billing_type' => (string) $request->input('billing_type', ''),
                'payment_method' => (string) $request->input('payment_method', ''),
                'status' => (string) $request->input('status', ''),
                'search' => (string) $request->input('search', ''),
            ],
        ]);
    }

    /**
     * Export filtered accounts ledger as a real Excel (.xlsx) workbook.
     */
    public function exportExcel(Request $request): Response
    {
        $orders = $this->buildFilteredQuery($request)
            ->with(['invoice', 'items'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $headers = [
            'Date',
            'Order / Bill #',
            'Invoice #',
            'Customer Name',
            'Phone',
            'Email',
            'Products',
            'Payment Method',
            'Split Breakdown',
            'Subtotal (INR)',
            'Discount (INR)',
            'Taxable Value (INR)',
            'CGST (INR)',
            'SGST (INR)',
            'IGST (INR)',
            'Total GST (INR)',
            'Shipping (INR)',
            'Gateway Fee (INR)',
            'Total Amount (INR)',
            'Actual Paid (INR)',
            'Order Status',
            'Payment Status',
        ];

        $rows = $orders->map(function (Order $order): array {
            $splitText = '';
            if (is_array($order->payment_details) && array_is_list($order->payment_details) && count($order->payment_details) > 0) {
                $splitText = collect($order->payment_details)
                    ->map(static fn (array $p): string => ($p['method'] ?? 'Payment').': '.number_format((float) ($p['amount'] ?? 0), 2))
                    ->implode(' | ');
            }

            $productsText = $order->items
                ->map(static fn ($i): string => $i->product_name.' x'.$i->quantity)
                ->implode(', ');

            $paidAmount = $order->payment_status === 'paid' && ! $order->isCancelled()
                ? round((float) $order->grand_total, 2)
                : 0.0;

            return [
                $order->created_at?->format('Y-m-d H:i') ?? '',
                (string) $order->order_number,
                (string) ($order->invoice?->invoice_number ?? ''),
                (string) $order->customer_name,
                (string) ($order->customer_phone ?? ''),
                (string) ($order->customer_email ?? ''),
                $productsText,
                (string) ($order->payment_method ?: 'Razorpay'),
                $splitText,
                round((float) $order->subtotal, 2),
                round((float) $order->discount_amount, 2),
                round((float) $order->taxable_amount, 2),
                round((float) $order->cgst_amount, 2),
                round((float) $order->sgst_amount, 2),
                round((float) $order->igst_amount, 2),
                round((float) $order->total_tax, 2),
                round((float) $order->shipping_fee, 2),
                round((float) $order->gateway_fee, 2),
                round((float) $order->grand_total, 2),
                $paidAmount,
                ucfirst((string) $order->order_status),
                ucfirst((string) $order->payment_status),
            ];
        })->all();

        $binary = SimpleXlsxExporter::build($headers, $rows, 'Accounts Ledger');
        $filename = 'menahem-accounts-'.Carbon::now()->format('Ymd-His').'.xlsx';

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Export filtered accounts ledger as a formatted A4 PDF report.
     */
    public function exportPdf(Request $request): Response
    {
        $query = $this->buildFilteredQuery($request);
        $orders = (clone $query)
            ->with('invoice')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
        $summary = $this->computeSummary(clone $query);

        $pdf = Pdf::loadView('admin.accounts.pdf', [
            'orders' => $orders,
            'summary' => $summary,
            'filters' => [
                'date_from' => (string) $request->input('date_from', ''),
                'date_to' => (string) $request->input('date_to', ''),
                'billing_type' => (string) $request->input('billing_type', ''),
                'payment_method' => (string) $request->input('payment_method', ''),
                'status' => (string) $request->input('status', ''),
                'search' => (string) $request->input('search', ''),
            ],
            'generatedAt' => Carbon::now(),
        ])->setPaper('a4', 'landscape')->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('menahem-accounts-'.Carbon::now()->format('Ymd-His').'.pdf');
    }

    /**
     * Cancel a bill/order from Accounts and restore product stock if applicable.
     */
    public function cancel(Request $request, Order $order): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        if ($order->isCancelled()) {
            return back()->with('error', "Bill #{$order->order_number} is already cancelled.");
        }

        $validated = $request->validate([
            'cancellation_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = trim((string) ($validated['cancellation_reason'] ?? ''));
        $noteEntry = '[Cancelled on '.Carbon::now()->format('d M Y, h:i A').' by '.(auth()->user()?->name ?? 'Admin').']'
            .($reason !== '' ? " Reason: {$reason}" : '');

        $previousStatus = (string) $order->order_status;

        DB::transaction(function () use ($order, $noteEntry): void {
            $wasPaid = $order->isPaid();

            $order->update([
                'order_status' => 'cancelled',
                'payment_status' => $wasPaid ? 'refunded' : 'failed',
                'notes' => trim(($order->notes ? $order->notes."\n" : '').$noteEntry),
            ]);

            if ($wasPaid) {
                $this->stockService->restoreStockForOrder($order, "Bill #{$order->order_number} cancelled from Accounts");
            }
        });

        $this->orderEmailService->sendOrderStatusUpdate($order->fresh(), $previousStatus);

        return back()->with('success', "Bill #{$order->order_number} has been cancelled and stock restored.");
    }

    /**
     * Build the filtered orders query for index and exports.
     */
    protected function buildFilteredQuery(Request $request): Builder
    {
        $query = Order::query();

        $dateFrom = trim((string) $request->input('date_from', ''));
        if ($dateFrom !== '') {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        $dateTo = trim((string) $request->input('date_to', ''));
        if ($dateTo !== '') {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $billingType = trim((string) $request->input('billing_type', ''));
        if (in_array($billingType, ['walk_in', 'manual_order', 'website'], true)) {
            $query->where('billing_type', $billingType);
        }

        $paymentMethod = trim((string) $request->input('payment_method', ''));
        if ($paymentMethod !== '') {
            if ($paymentMethod === 'Split') {
                $query->where('payment_method', 'like', 'Split%');
            } else {
                $query->where(function (Builder $q) use ($paymentMethod): void {
                    $q->where('payment_method', $paymentMethod)
                        ->orWhere('payment_method', 'like', "%{$paymentMethod}%");
                });
            }
        }

        $status = trim((string) $request->input('status', ''));
        if ($status !== '') {
            if ($status === 'cancelled') {
                $query->where('order_status', 'cancelled');
            } elseif ($status === 'active') {
                $query->where('order_status', '!=', 'cancelled');
            } else {
                $query->where('order_status', $status);
            }
        }

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('order_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * Compute aggregate financial summary for the filtered query.
     *
     * @return array<string, int|float>
     */
    protected function computeSummary(Builder $query): array
    {
        $allOrders = $query->get([
            'id',
            'subtotal',
            'discount_amount',
            'taxable_amount',
            'total_tax',
            'grand_total',
            'order_status',
            'payment_status',
            'payment_method',
            'payment_details',
        ]);

        $active = $allOrders->where('order_status', '!=', 'cancelled')->where('payment_status', 'paid');
        $cancelled = $allOrders->where('order_status', 'cancelled');

        $cashTotal = 0.0;
        $upiTotal = 0.0;
        $cardTotal = 0.0;
        $onlineTotal = 0.0;

        foreach ($active as $ord) {
            if (is_array($ord->payment_details) && array_is_list($ord->payment_details) && count($ord->payment_details) > 0) {
                foreach ($ord->payment_details as $entry) {
                    if (! is_array($entry)) {
                        continue;
                    }
                    $m = strtolower((string) ($entry['method'] ?? ''));
                    $amt = (float) ($entry['amount'] ?? 0);
                    if ($m === 'cash') {
                        $cashTotal += $amt;
                    } elseif ($m === 'upi') {
                        $upiTotal += $amt;
                    } elseif ($m === 'card') {
                        $cardTotal += $amt;
                    } else {
                        $onlineTotal += $amt;
                    }
                }
            } else {
                $m = strtolower((string) ($ord->payment_method ?? ''));
                $amt = (float) $ord->grand_total;
                if ($m === 'cash') {
                    $cashTotal += $amt;
                } elseif (str_contains($m, 'upi')) {
                    $upiTotal += $amt;
                } elseif (str_contains($m, 'card')) {
                    $cardTotal += $amt;
                } else {
                    $onlineTotal += $amt;
                }
            }
        }

        return [
            'total_count' => $allOrders->count(),
            'active_count' => $active->count(),
            'cancelled_count' => $cancelled->count(),
            'gross_sales' => round((float) $active->sum('grand_total'), 2),
            'total_discount' => round((float) $active->sum('discount_amount'), 2),
            'total_taxable' => round((float) $active->sum('taxable_amount'), 2),
            'total_gst' => round((float) $active->sum('total_tax'), 2),
            'cancelled_amount' => round((float) $cancelled->sum('grand_total'), 2),
            'cash_total' => round($cashTotal, 2),
            'upi_total' => round($upiTotal, 2),
            'card_total' => round($cardTotal, 2),
            'online_total' => round($onlineTotal, 2),
        ];
    }

    /**
     * Display the Accounts Purchase Ledger reading directly from Purchase Management records.
     */
    public function purchases(Request $request): View
    {
        $query = $this->buildPurchaseFilteredQuery($request);

        $relations = ['items'];
        if (Schema::hasTable('vendors')) {
            $relations[] = 'vendor';
        }
        if (Schema::hasTable('purchase_payments')) {
            $relations[] = 'payments';
        }

        $purchases = (clone $query)
            ->with($relations)
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $summary = $this->computePurchaseSummary(clone $query);

        return view('admin.accounts.purchases', [
            'purchases' => $purchases,
            'summary' => $summary,
            'filters' => [
                'date_from' => (string) $request->input('date_from', ''),
                'date_to' => (string) $request->input('date_to', ''),
                'payment_method' => (string) $request->input('payment_method', ''),
                'payment_status' => (string) $request->input('payment_status', ''),
                'search' => (string) $request->input('search', ''),
            ],
        ]);
    }

    /**
     * Export filtered Purchase Ledger as an Excel-compatible CSV file.
     */
    public function exportPurchasesExcel(Request $request): StreamedResponse
    {
        $purchases = $this->buildPurchaseFilteredQuery($request)
            ->with('payments')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get();

        $filename = 'menahem-purchase-ledger-'.Carbon::now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($purchases): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Purchase Date',
                'Purchase #',
                'Supplier Invoice #',
                'Vendor Name',
                'Phone',
                'Payment Method',
                'Payment Breakdown',
                'Subtotal',
                'Discount',
                'Taxable Amount',
                'Tax / GST',
                'Total Amount',
                'Total Paid',
                'Balance Due',
                'Payment Status',
            ]);

            foreach ($purchases as $purchase) {
                $breakdown = $purchase->payments->count() > 0
                    ? $purchase->payments->map(fn ($p): string => $p->payment_method.': ₹'.number_format((float) $p->amount, 2))->implode(' + ')
                    : $purchase->payment_method;

                fputcsv($handle, [
                    $purchase->purchase_date?->format('Y-m-d') ?? '',
                    $purchase->purchase_number,
                    $purchase->invoice_number ?? '',
                    $purchase->supplier_name,
                    $purchase->supplier_phone ?? '',
                    $purchase->is_split_payment ? 'Split' : $purchase->payment_method,
                    $breakdown,
                    number_format((float) $purchase->subtotal, 2, '.', ''),
                    number_format((float) $purchase->discount_amount, 2, '.', ''),
                    number_format((float) $purchase->taxable_amount, 2, '.', ''),
                    number_format((float) $purchase->tax_amount, 2, '.', ''),
                    number_format((float) $purchase->total_amount, 2, '.', ''),
                    number_format((float) $purchase->total_paid, 2, '.', ''),
                    number_format((float) $purchase->balance_due, 2, '.', ''),
                    ucfirst($purchase->payment_status),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Export filtered Purchase Ledger as PDF.
     */
    public function exportPurchasesPdf(Request $request): Response
    {
        $query = $this->buildPurchaseFilteredQuery($request);

        $purchases = (clone $query)
            ->with('payments')
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->get();

        $summary = $this->computePurchaseSummary(clone $query);

        $pdf = Pdf::loadView('admin.accounts.purchases-pdf', [
            'purchases' => $purchases,
            'summary' => $summary,
            'filters' => [
                'date_from' => (string) $request->input('date_from', ''),
                'date_to' => (string) $request->input('date_to', ''),
                'payment_method' => (string) $request->input('payment_method', ''),
                'payment_status' => (string) $request->input('payment_status', ''),
                'search' => (string) $request->input('search', ''),
            ],
            'generatedAt' => Carbon::now(),
        ])->setPaper('a4', 'landscape');

        return $pdf->download('menahem-purchase-ledger-'.Carbon::now()->format('Ymd-His').'.pdf');
    }

    /**
     * Build filtered Purchase query for Purchase Ledger.
     */
    protected function buildPurchaseFilteredQuery(Request $request): Builder
    {
        $query = Purchase::query();

        if ($from = trim((string) $request->input('date_from', ''))) {
            $query->whereDate('purchase_date', '>=', $from);
        }

        if ($to = trim((string) $request->input('date_to', ''))) {
            $query->whereDate('purchase_date', '<=', $to);
        }

        if ($method = trim((string) $request->input('payment_method', ''))) {
            if ($method === 'Split') {
                $query->where('is_split_payment', true);
            } else {
                $query->where(function (Builder $q) use ($method): void {
                    $q->where('payment_method', $method)
                        ->orWhereHas('payments', fn (Builder $pq) => $pq->where('payment_method', $method));
                });
            }
        }

        if ($status = trim((string) $request->input('payment_status', ''))) {
            $query->where('payment_status', $status);
        }

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('purchase_number', 'like', "%{$search}%")
                    ->orWhere('supplier_name', 'like', "%{$search}%")
                    ->orWhere('supplier_phone', 'like', "%{$search}%")
                    ->orWhere('invoice_number', 'like', "%{$search}%")
                    ->orWhere('payment_reference', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * Compute KPI totals for Purchase Ledger.
     *
     * @return array<string, float|int>
     */
    protected function computePurchaseSummary(Builder $query): array
    {
        $hasPaymentsTable = Schema::hasTable('purchase_payments');
        $hasTotalPaid = Schema::hasColumn('purchases', 'total_paid');
        $hasBalanceDue = Schema::hasColumn('purchases', 'balance_due');
        $hasTaxable = Schema::hasColumn('purchases', 'taxable_amount');
        $hasIsSplit = Schema::hasColumn('purchases', 'is_split_payment');

        $columns = ['id', 'total_amount', 'discount_amount', 'tax_amount', 'payment_method', 'payment_status'];
        if ($hasTotalPaid) {
            $columns[] = 'total_paid';
        }
        if ($hasBalanceDue) {
            $columns[] = 'balance_due';
        }
        if ($hasTaxable) {
            $columns[] = 'taxable_amount';
        }
        if ($hasIsSplit) {
            $columns[] = 'is_split_payment';
        }

        $all = ($hasPaymentsTable ? $query->with('payments') : $query)->get($columns);

        $cashTotal = 0.0;
        $upiTotal = 0.0;
        $otherTotal = 0.0;
        $totalPaidSum = 0.0;
        $balanceDueSum = 0.0;

        foreach ($all as $purchase) {
            $paid = $hasTotalPaid
                ? (float) $purchase->total_paid
                : ($purchase->payment_status === 'paid' ? (float) $purchase->total_amount : 0.0);
            $balance = $hasBalanceDue
                ? (float) $purchase->balance_due
                : max(0.0, (float) $purchase->total_amount - $paid);

            $totalPaidSum += $paid;
            $balanceDueSum += $balance;

            if ($hasPaymentsTable && $purchase->payments->count() > 0) {
                foreach ($purchase->payments as $payment) {
                    $m = strtolower((string) $payment->payment_method);
                    $amt = (float) $payment->amount;
                    if ($m === 'cash') {
                        $cashTotal += $amt;
                    } elseif ($m === 'upi') {
                        $upiTotal += $amt;
                    } else {
                        $otherTotal += $amt;
                    }
                }
            } else {
                $m = strtolower((string) $purchase->payment_method);
                if ($m === 'cash') {
                    $cashTotal += $paid;
                } elseif ($m === 'upi') {
                    $upiTotal += $paid;
                } else {
                    $otherTotal += $paid;
                }
            }
        }

        return [
            'total_count' => $all->count(),
            'total_amount' => round((float) $all->sum('total_amount'), 2),
            'total_paid' => round($totalPaidSum, 2),
            'balance_due' => round($balanceDueSum, 2),
            'total_discount' => round((float) $all->sum('discount_amount'), 2),
            'total_tax' => round((float) $all->sum('tax_amount'), 2),
            'pending_count' => $all->whereIn('payment_status', ['pending', 'partial'])->count(),
            'cash_total' => round($cashTotal, 2),
            'upi_total' => round($upiTotal, 2),
            'other_total' => round($otherTotal, 2),
        ];
    }

    /**
     * Razorpay Payment Gateway Charges & Settlement Reconciliation Expense Ledger.
     */
    public function razorpayCharges(Request $request): View
    {
        $query = $this->buildRazorpayChargesQuery($request);

        $allMatching = (clone $query)->get();
        $summary = $this->computeRazorpayChargesSummary($allMatching);

        $transactions = $query->paginate(20)->withQueryString();

        return view('admin.accounts.razorpay-charges', [
            'transactions' => $transactions,
            'summary' => $summary,
            'filters' => [
                'from_date' => (string) $request->input('from_date', ''),
                'to_date' => (string) $request->input('to_date', ''),
                'reconciliation_status' => (string) $request->input('reconciliation_status', ''),
                'search' => trim((string) $request->input('search', '')),
            ],
        ]);
    }

    /**
     * Export filtered Razorpay gateway charges as a real Excel (.xlsx) file.
     */
    public function exportRazorpayChargesExcel(Request $request): Response
    {
        $transactions = $this->buildRazorpayChargesQuery($request)->get();
        $summary = $this->computeRazorpayChargesSummary($transactions);

        $headers = [
            'Payment Date',
            'Order ID',
            'Razorpay Payment ID',
            'Payment Amount (INR)',
            'Razorpay Fee (INR)',
            'GST on Fee (INR)',
            'Total Gateway Charges (INR)',
            'Settlement Adjustment (INR)',
            'Net Settlement (INR)',
            'Settlement Ref',
            'Reconciliation Status',
        ];

        $rows = $transactions->map(static function (RazorpayTransaction $tx): array {
            return [
                $tx->payment_date?->format('Y-m-d H:i') ?? '',
                $tx->order ? '#'.$tx->order->order_number : '—',
                (string) ($tx->razorpay_payment_id ?? ''),
                round((float) $tx->order_amount, 2),
                round((float) $tx->gateway_fee, 2),
                round((float) $tx->gateway_tax, 2),
                round((float) $tx->total_deduction, 2),
                round((float) $tx->settlement_adjustment, 2),
                round((float) $tx->net_settlement_amount, 2),
                (string) ($tx->settlement_id ?? ''),
                ucfirst((string) $tx->reconciliation_status),
            ];
        })->all();

        $rows[] = [
            'TOTAL',
            $transactions->count().' txn(s)',
            '',
            $summary['total_customer_payments'],
            round((float) $transactions->sum('gateway_fee'), 2),
            round((float) $transactions->sum('gateway_tax'), 2),
            $summary['total_gateway_deductions'],
            round((float) $transactions->sum('settlement_adjustment'), 2),
            $summary['total_net_settlement'],
            '',
            '',
        ];

        $binary = SimpleXlsxExporter::build($headers, $rows, 'Razorpay Charges');
        $filename = 'menahem-razorpay-charges-'.Carbon::now()->format('Ymd-His').'.xlsx';

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Export filtered Razorpay gateway charges as a formatted A4 PDF report.
     */
    public function exportRazorpayChargesPdf(Request $request): Response
    {
        $transactions = $this->buildRazorpayChargesQuery($request)->get();
        $summary = $this->computeRazorpayChargesSummary($transactions);

        $pdf = Pdf::loadView('admin.accounts.razorpay-charges-pdf', [
            'transactions' => $transactions,
            'summary' => $summary,
            'filters' => [
                'from_date' => (string) $request->input('from_date', ''),
                'to_date' => (string) $request->input('to_date', ''),
                'reconciliation_status' => (string) $request->input('reconciliation_status', ''),
                'search' => trim((string) $request->input('search', '')),
            ],
            'generatedAt' => Carbon::now(),
        ])->setPaper('a4', 'landscape')->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download('menahem-razorpay-charges-'.Carbon::now()->format('Ymd-His').'.pdf');
    }

    protected function buildRazorpayChargesQuery(Request $request): Builder
    {
        $query = RazorpayTransaction::query()->with('order')->orderBy('payment_date', 'desc')->orderBy('id', 'desc');

        if ($fromDate = $request->input('from_date')) {
            $query->whereDate('payment_date', '>=', $fromDate);
        }
        if ($toDate = $request->input('to_date')) {
            $query->whereDate('payment_date', '<=', $toDate);
        }
        if ($status = $request->input('reconciliation_status')) {
            $query->where('reconciliation_status', $status);
        }
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('razorpay_payment_id', 'like', "%{$search}%")
                    ->orWhere('settlement_id', 'like', "%{$search}%")
                    ->orWhereHas('order', static fn ($oq) => $oq->where('order_number', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    /**
     * @param  Collection<int, RazorpayTransaction>  $transactions
     * @return array<string, int|float>
     */
    protected function computeRazorpayChargesSummary($transactions): array
    {
        return [
            'total_customer_payments' => round((float) $transactions->sum('order_amount'), 2),
            'total_gateway_fee' => round((float) $transactions->sum('gateway_fee'), 2),
            'total_gateway_tax' => round((float) $transactions->sum('gateway_tax'), 2),
            'total_gateway_deductions' => round((float) $transactions->where('reconciliation_status', 'reconciled')->sum('total_deduction'), 2),
            'total_net_settlement' => round((float) $transactions->sum('net_settlement_amount'), 2),
            'pending_count' => $transactions->where('reconciliation_status', 'pending')->count(),
            'reconciled_count' => $transactions->where('reconciliation_status', 'reconciled')->count(),
        ];
    }

    /**
     * Reconcile or update actual Razorpay gateway fee & settlement details for a transaction.
     */
    public function reconcileRazorpayCharge(Request $request, RazorpayTransaction $transaction, RazorpayAccountingService $accountingService): RedirectResponse
    {
        $validated = $request->validate([
            'gateway_fee' => ['required', 'numeric', 'min:0'],
            'gateway_tax' => ['nullable', 'numeric', 'min:0'],
            'settlement_adjustment' => ['nullable', 'numeric'],
            'settlement_id' => ['nullable', 'string', 'max:100'],
            'razorpay_payment_id' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! $transaction->order) {
            return back()->withErrors(['gateway_fee' => 'Associated order not found for this transaction.']);
        }

        $accountingService->reconcileTransaction($transaction->order, $validated);

        return redirect()->route('admin.accounts.razorpay-charges')
            ->with('success', "Razorpay charge reconciled for Order #{$transaction->order->order_number}.");
    }
}
