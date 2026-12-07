<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountTransaction;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Services\AccountingService;
use App\Services\OrderEmailService;
use App\Services\StockService;
use App\Services\XlsxExportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountsController extends Controller
{
    public function __construct(
        protected StockService $stockService,
        protected OrderEmailService $orderEmailService,
        protected AccountingService $accountingService,
        protected XlsxExportService $xlsxExportService
    ) {}

    /**
     * Display the Accounts dashboard with Income, Expenses, Purchases, Debit/Credit Ledger, and Reports.
     */
    public function index(Request $request): View
    {
        $this->accountingService->syncExistingOrders();

        $activeTab = (string) $request->input('tab', 'income');
        if (! in_array($activeTab, ['income', 'expenses', 'purchases', 'ledger', 'reports'], true)) {
            $activeTab = 'income';
        }

        $ordersQuery = $this->buildFilteredQuery($request);
        $orders = (clone $ordersQuery)
            ->with(['items', 'invoice'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'income_page')
            ->withQueryString();

        $expensesQuery = $this->buildExpenseQuery($request);
        $expenses = (clone $expensesQuery)
            ->with(['purchase', 'stockAdjustment', 'creator'])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'expense_page')
            ->withQueryString();

        $purchasesQuery = $this->buildPurchaseQuery($request);
        $purchases = (clone $purchasesQuery)
            ->with(['items', 'creator'])
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate(20, ['*'], 'purchase_page')
            ->withQueryString();

        $ledgerQuery = $this->buildLedgerQuery($request);
        $ledgerEntries = (clone $ledgerQuery)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'ledger_page')
            ->withQueryString();

        $summary = $this->computeSummary(clone $ordersQuery, $request);

        return view('admin.accounts.index', [
            'activeTab' => $activeTab,
            'orders' => $orders,
            'expenses' => $expenses,
            'purchases' => $purchases,
            'ledgerEntries' => $ledgerEntries,
            'products' => Product::orderBy('name')->get(['id', 'name', 'sku']),
            'expenseCategories' => $this->expenseCategories(),
            'summary' => $summary,
            'filters' => [
                'date_from' => (string) $request->input('date_from', ''),
                'date_to' => (string) $request->input('date_to', ''),
                'billing_type' => (string) $request->input('billing_type', ''),
                'payment_method' => (string) $request->input('payment_method', ''),
                'status' => (string) $request->input('status', ''),
                'category' => (string) $request->input('category', ''),
                'transaction_type' => (string) $request->input('transaction_type', ''),
                'purchase_reference' => (string) $request->input('purchase_reference', ''),
                'product_id' => (string) $request->input('product_id', ''),
                'search' => (string) $request->input('search', ''),
            ],
        ]);
    }

    /**
     * Store a manual operating expense.
     */
    public function storeExpense(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        $validated = $request->validate([
            'category' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expense_date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'max:60'],
            'reference_number' => ['nullable', 'string', 'max:64', Rule::unique('expenses', 'reference_number')],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $ref = trim((string) ($validated['reference_number'] ?? ''));
        if ($ref === '') {
            $prefix = 'EXP-'.Carbon::now()->format('Ymd').'-';
            $seq = Expense::where('reference_number', 'like', $prefix.'%')->count() + 1;
            do {
                $ref = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                $seq++;
            } while (Expense::where('reference_number', $ref)->exists());
        }

        DB::transaction(function () use ($validated, $ref): void {
            $expense = Expense::create([
                'reference_number' => $ref,
                'expense_type' => 'operating',
                'category' => $validated['category'],
                'description' => $validated['description'],
                'amount' => round((float) $validated['amount'], 2),
                'expense_date' => $validated['expense_date'],
                'payment_method' => $validated['payment_method'],
                'status' => 'active',
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);

            $this->accountingService->recordManualExpense($expense, auth()->id());
        });

        return redirect()
            ->route('admin.accounts.index', ['tab' => 'expenses'])
            ->with('success', "Expense #{$ref} recorded and posted to Accounts.");
    }

    /**
     * Void a manual operating expense using a reversal entry.
     */
    public function voidExpense(Request $request, Expense $expense): RedirectResponse
    {
        abort_unless(auth()->user()?->canEditContent(), 403);

        if ($expense->purchase_id !== null) {
            return back()->with('error', 'Purchase-linked expenses must be edited or cancelled from Purchase History.');
        }

        if ($expense->isVoided()) {
            return back()->with('error', "Expense #{$expense->reference_number} is already voided.");
        }

        $reason = trim((string) $request->input('reason', 'Voided by admin'));

        DB::transaction(function () use ($expense, $reason): void {
            $this->accountingService->voidManualExpense($expense, $reason, auth()->id());
        });

        return redirect()
            ->route('admin.accounts.index', ['tab' => 'expenses'])
            ->with('success', "Expense #{$expense->reference_number} voided with reversal entry.");
    }

    /**
     * Export structured Accounts Reports in PDF or Excel (.xlsx).
     */
    public function exportReport(Request $request): Response
    {
        $this->accountingService->syncExistingOrders();

        $reportType = (string) $request->input('report_type', 'complete');
        $format = strtolower((string) $request->input('format', 'pdf'));

        if (! in_array($reportType, ['income', 'expenses', 'purchases', 'debit_credit', 'complete', 'stock_valuation'], true)) {
            $reportType = 'complete';
        }

        $summary = $this->computeSummary($this->buildFilteredQuery($request), $request);
        $reportData = $this->buildReportDataset($reportType, $request, $summary);

        if ($format === 'xlsx') {
            return $this->xlsxExportService->download(
                $reportData['filename'],
                $reportData['sheet_title'],
                $reportData['headers'],
                $reportData['rows']
            );
        }

        $pdf = Pdf::loadView('admin.accounts.report-pdf', [
            'reportType' => $reportType,
            'reportTitle' => $reportData['title'],
            'headers' => $reportData['headers'],
            'rows' => $reportData['rows'],
            'totalsRow' => $reportData['totals_row'] ?? null,
            'summary' => $summary,
            'filters' => [
                'date_from' => (string) $request->input('date_from', ''),
                'date_to' => (string) $request->input('date_to', ''),
                'transaction_type' => (string) $request->input('transaction_type', ''),
                'category' => (string) $request->input('category', ''),
                'payment_method' => (string) $request->input('payment_method', ''),
                'purchase_reference' => (string) $request->input('purchase_reference', ''),
            ],
            'generatedAt' => Carbon::now(),
        ])->setPaper('a4', 'landscape')->setOption('defaultFont', 'DejaVu Sans');

        return $pdf->download($reportData['filename'].'.pdf');
    }

    /**
     * Export filtered accounts ledger as an Excel-compatible CSV file (preserved for compatibility).
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $orders = $this->buildFilteredQuery($request)
            ->with('invoice')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $filename = 'menahem-accounts-'.Carbon::now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($orders): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Date',
                'Order / Bill #',
                'Invoice #',
                'Customer Name',
                'Phone',
                'Email',
                'Payment Method',
                'Split Breakdown',
                'Subtotal (Incl. GST)',
                'Discount',
                'Taxable Value',
                'CGST',
                'SGST',
                'IGST',
                'Total GST',
                'Shipping',
                'Gateway Fee',
                'Grand Total',
                'Order Status',
                'Payment Status',
            ]);

            foreach ($orders as $order) {
                $splitText = '';
                if (is_array($order->payment_details) && count($order->payment_details) > 0) {
                    $splitText = collect($order->payment_details)
                        ->map(static fn (array $p): string => ($p['method'] ?? 'Payment').': '.number_format((float) ($p['amount'] ?? 0), 2))
                        ->implode(' | ');
                }

                fputcsv($handle, [
                    $order->created_at?->format('Y-m-d H:i') ?? '',
                    $order->order_number,
                    $order->invoice?->invoice_number ?? '',
                    $order->customer_name,
                    $order->customer_phone,
                    $order->customer_email,
                    $order->payment_method ?: 'Razorpay',
                    $splitText,
                    number_format((float) $order->subtotal, 2, '.', ''),
                    number_format((float) $order->discount_amount, 2, '.', ''),
                    number_format((float) $order->taxable_amount, 2, '.', ''),
                    number_format((float) $order->cgst_amount, 2, '.', ''),
                    number_format((float) $order->sgst_amount, 2, '.', ''),
                    number_format((float) $order->igst_amount, 2, '.', ''),
                    number_format((float) $order->total_tax, 2, '.', ''),
                    number_format((float) $order->shipping_fee, 2, '.', ''),
                    number_format((float) $order->gateway_fee, 2, '.', ''),
                    number_format((float) $order->grand_total, 2, '.', ''),
                    ucfirst((string) $order->order_status),
                    ucfirst((string) $order->payment_status),
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Export filtered accounts ledger as a formatted A4 PDF report (preserved for compatibility).
     */
    public function exportPdf(Request $request): Response
    {
        $query = $this->buildFilteredQuery($request);
        $orders = (clone $query)
            ->with('invoice')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
        $summary = $this->computeSummary(clone $query, $request);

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
     * Build the filtered orders query for income & exports.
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

    protected function buildExpenseQuery(Request $request): Builder
    {
        $query = Expense::query();

        if ($dateFrom = trim((string) $request->input('date_from', ''))) {
            $query->whereDate('expense_date', '>=', $dateFrom);
        }
        if ($dateTo = trim((string) $request->input('date_to', ''))) {
            $query->whereDate('expense_date', '<=', $dateTo);
        }
        if ($category = trim((string) $request->input('category', ''))) {
            $query->where('category', $category);
        }
        if ($paymentMethod = trim((string) $request->input('payment_method', ''))) {
            $query->where('payment_method', 'like', "%{$paymentMethod}%");
        }
        if ($purchaseRef = trim((string) $request->input('purchase_reference', ''))) {
            $query->where('reference_number', 'like', "%{$purchaseRef}%");
        }
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    protected function buildPurchaseQuery(Request $request): Builder
    {
        $query = Purchase::query();

        if ($dateFrom = trim((string) $request->input('date_from', ''))) {
            $query->whereDate('purchase_date', '>=', $dateFrom);
        }
        if ($dateTo = trim((string) $request->input('date_to', ''))) {
            $query->whereDate('purchase_date', '<=', $dateTo);
        }
        if ($paymentMethod = trim((string) $request->input('payment_method', ''))) {
            $query->where('payment_method', 'like', "%{$paymentMethod}%");
        }
        if ($purchaseRef = trim((string) $request->input('purchase_reference', ''))) {
            $query->where('reference_number', 'like', "%{$purchaseRef}%");
        }
        if ($productId = trim((string) $request->input('product_id', ''))) {
            $query->whereHas('items', fn (Builder $q) => $q->where('product_id', (int) $productId));
        }
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('supplier_name', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    protected function buildLedgerQuery(Request $request): Builder
    {
        $query = AccountTransaction::query();

        if ($dateFrom = trim((string) $request->input('date_from', ''))) {
            $query->whereDate('transaction_date', '>=', $dateFrom);
        }
        if ($dateTo = trim((string) $request->input('date_to', ''))) {
            $query->whereDate('transaction_date', '<=', $dateTo);
        }
        if ($txType = trim((string) $request->input('transaction_type', ''))) {
            if ($txType === 'debit' || $txType === 'credit') {
                $query->where('entry_type', $txType);
            } else {
                $query->where('source_type', $txType);
            }
        }
        if ($paymentMethod = trim((string) $request->input('payment_method', ''))) {
            $query->where('payment_method', 'like', "%{$paymentMethod}%");
        }
        if ($purchaseRef = trim((string) $request->input('purchase_reference', ''))) {
            $query->where('reference_number', 'like', "%{$purchaseRef}%");
        }
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('reference_number', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('account_name', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * Compute aggregate financial summary for the filtered queries.
     *
     * @return array<string, int|float>
     */
    protected function computeSummary(Builder $ordersQuery, Request $request): array
    {
        $allOrders = $ordersQuery->get([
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

        $active = $allOrders->where('order_status', '!=', 'cancelled');
        $cancelled = $allOrders->where('order_status', 'cancelled');

        $cashTotal = 0.0;
        $upiTotal = 0.0;
        $cardTotal = 0.0;
        $onlineTotal = 0.0;

        foreach ($active as $ord) {
            if (is_array($ord->payment_details) && count($ord->payment_details) > 0) {
                foreach ($ord->payment_details as $entry) {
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
                } elseif ($m === 'upi') {
                    $upiTotal += $amt;
                } elseif ($m === 'card') {
                    $cardTotal += $amt;
                } else {
                    $onlineTotal += $amt;
                }
            }
        }

        // Operating Expenses (manual operating + inventory write-offs) — excludes inventory_purchase to avoid double counting
        $operatingExpenses = (float) $this->buildExpenseQuery($request)
            ->where('status', 'active')
            ->where('expense_type', '!=', 'inventory_purchase')
            ->sum('amount');

        $activePurchases = $this->buildPurchaseQuery($request)
            ->where('status', 'completed')
            ->get(['total_amount', 'additional_expenses', 'payment_method']);

        $purchaseAdditionalExpenses = (float) $activePurchases->sum('additional_expenses');
        $totalPurchaseValue = (float) $activePurchases->sum('total_amount');
        $totalExpenses = round($operatingExpenses + $purchaseAdditionalExpenses, 2);

        $ledgerQuery = $this->buildLedgerQuery($request);
        $totalDebit = round((float) (clone $ledgerQuery)->sum('debit_amount'), 2);
        $totalCredit = round((float) (clone $ledgerQuery)->sum('credit_amount'), 2);

        $stockValue = Schema::hasColumn('products', 'cost_price')
            ? round((float) Product::sum(DB::raw('stock_quantity * cost_price')), 2)
            : 0.0;
        $totalIncome = round((float) $active->sum('grand_total'), 2);
        $netBalance = round($totalIncome - $totalExpenses, 2);

        return [
            'total_count' => $allOrders->count(),
            'active_count' => $active->count(),
            'cancelled_count' => $cancelled->count(),
            'gross_sales' => $totalIncome,
            'total_income' => $totalIncome,
            'total_expenses' => $totalExpenses,
            'total_purchase_value' => round($totalPurchaseValue, 2),
            'stock_value' => $stockValue,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'net_balance' => $netBalance,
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
     * Build unified report dataset for both PDF and XLSX so exported numbers match dashboard.
     *
     * @param  array<string, int|float>  $summary
     * @return array<string, mixed>
     */
    protected function buildReportDataset(string $reportType, Request $request, array $summary): array
    {
        $stamp = Carbon::now()->format('Ymd-His');

        if ($reportType === 'income') {
            $orders = $this->buildFilteredQuery($request)->with('invoice')->orderByDesc('created_at')->get();
            $rows = $orders->map(fn (Order $o): array => [
                $o->created_at?->format('Y-m-d') ?? '',
                $o->order_number,
                $o->invoice?->invoice_number ?? '—',
                $o->customer_name,
                $o->payment_method ?: 'Razorpay',
                ucfirst((string) $o->order_status),
                0.00,
                $o->isCancelled() ? 0.00 : round((float) $o->grand_total, 2),
            ])->all();

            return [
                'title' => 'Income Report',
                'sheet_title' => 'Income Report',
                'filename' => "menahem-income-report-{$stamp}",
                'headers' => ['Date', 'Reference #', 'Invoice #', 'Customer', 'Payment Method', 'Status', 'Debit (₹)', 'Credit (₹)'],
                'rows' => $rows,
                'totals_row' => ['TOTAL', '', '', '', '', '', 0.00, $summary['total_income']],
            ];
        }

        if ($reportType === 'expenses') {
            $expenses = $this->buildExpenseQuery($request)->orderByDesc('expense_date')->get();
            $rows = $expenses->map(fn (Expense $e): array => [
                $e->expense_date?->format('Y-m-d') ?? '',
                $e->reference_number,
                $e->category,
                $e->description,
                $e->payment_method,
                ucfirst($e->status),
                $e->isVoided() ? 0.00 : round((float) $e->amount, 2),
                0.00,
            ])->all();

            $activeTotal = round((float) $expenses->where('status', 'active')->sum('amount'), 2);

            return [
                'title' => 'Expense Report',
                'sheet_title' => 'Expense Report',
                'filename' => "menahem-expense-report-{$stamp}",
                'headers' => ['Date', 'Reference #', 'Category', 'Description', 'Payment Method', 'Status', 'Debit (₹)', 'Credit (₹)'],
                'rows' => $rows,
                'totals_row' => ['TOTAL', '', '', '', '', '', $activeTotal, 0.00],
            ];
        }

        if ($reportType === 'purchases') {
            $purchases = $this->buildPurchaseQuery($request)->with('items')->orderByDesc('purchase_date')->get();
            $rows = $purchases->map(fn (Purchase $p): array => [
                $p->purchase_date?->format('Y-m-d') ?? '',
                $p->reference_number,
                $p->supplier_name ?: '—',
                $p->items->map(fn ($i) => "{$i->product_name} (x{$i->quantity})")->implode(', '),
                $p->payment_method,
                round((float) $p->subtotal, 2),
                round((float) $p->additional_expenses, 2),
                round((float) $p->total_amount, 2),
                ucfirst($p->status),
            ])->all();

            return [
                'title' => 'Purchase Report',
                'sheet_title' => 'Purchase Report',
                'filename' => "menahem-purchase-report-{$stamp}",
                'headers' => ['Date', 'Purchase Ref #', 'Supplier', 'Products', 'Payment Method', 'Subtotal (₹)', 'Addl. Expenses (₹)', 'Total (₹)', 'Status'],
                'rows' => $rows,
                'totals_row' => ['TOTAL', '', '', '', '', '', '', $summary['total_purchase_value'], ''],
            ];
        }

        if ($reportType === 'stock_valuation') {
            $products = Product::orderBy('name')->get();
            $rows = $products->map(fn (Product $p): array => [
                $p->sku ?: 'SKU-'.$p->id,
                $p->name,
                $p->category,
                (int) $p->stock_quantity,
                round((float) $p->cost_price, 2),
                round((float) $p->numeric_price, 2),
                round((float) $p->stock_quantity * (float) $p->cost_price, 2),
                round((float) $p->stock_quantity * (float) $p->numeric_price, 2),
            ])->all();

            $totalCostVal = round((float) $products->sum(fn ($p) => $p->stock_quantity * $p->cost_price), 2);
            $totalRetailVal = round((float) $products->sum(fn ($p) => $p->stock_quantity * $p->numeric_price), 2);

            return [
                'title' => 'Stock Valuation Report',
                'sheet_title' => 'Stock Valuation',
                'filename' => "menahem-stock-valuation-{$stamp}",
                'headers' => ['SKU', 'Product', 'Category', 'Available Qty', 'Unit Cost (₹)', 'Selling Price (₹)', 'Stock Value @ Cost (₹)', 'Retail Value (₹)'],
                'rows' => $rows,
                'totals_row' => ['TOTAL', '', '', (int) $products->sum('stock_quantity'), '', '', $totalCostVal, $totalRetailVal],
            ];
        }

        if ($reportType === 'debit_credit') {
            $entries = $this->buildLedgerQuery($request)->orderByDesc('transaction_date')->orderByDesc('id')->get();
            $rows = $entries->map(fn (AccountTransaction $t): array => [
                $t->transaction_date?->format('Y-m-d') ?? '',
                $t->reference_number,
                $t->account_name,
                $t->description,
                $t->payment_method ?: '—',
                round((float) $t->debit_amount, 2),
                round((float) $t->credit_amount, 2),
            ])->all();

            return [
                'title' => 'Debit & Credit Ledger Report',
                'sheet_title' => 'Debit and Credit',
                'filename' => "menahem-debit-credit-report-{$stamp}",
                'headers' => ['Date', 'Reference #', 'Account', 'Description', 'Payment Method', 'Debit (₹)', 'Credit (₹)'],
                'rows' => $rows,
                'totals_row' => ['TOTAL', '', '', '', '', $summary['total_debit'], $summary['total_credit']],
            ];
        }

        // Complete Accounts Report
        $entries = $this->buildLedgerQuery($request)->orderByDesc('transaction_date')->orderByDesc('id')->get();
        $rows = $entries->map(fn (AccountTransaction $t): array => [
            $t->transaction_date?->format('Y-m-d') ?? '',
            $t->reference_number,
            ucfirst(str_replace('_', ' ', $t->source_type)),
            $t->account_name,
            $t->description,
            $t->payment_method ?: '—',
            round((float) $t->debit_amount, 2),
            round((float) $t->credit_amount, 2),
        ])->all();

        return [
            'title' => 'Complete Accounts Report',
            'sheet_title' => 'Complete Accounts',
            'filename' => "menahem-complete-accounts-{$stamp}",
            'headers' => ['Date', 'Reference #', 'Source Type', 'Account', 'Description', 'Payment Method', 'Debit (₹)', 'Credit (₹)'],
            'rows' => $rows,
            'totals_row' => ['TOTAL', '', '', '', '', '', $summary['total_debit'], $summary['total_credit']],
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function expenseCategories(): array
    {
        return [
            'Rent',
            'Utilities',
            'Packaging',
            'Shipping & Freight',
            'Marketing',
            'Salaries',
            'Maintenance',
            'Miscellaneous',
        ];
    }
}
