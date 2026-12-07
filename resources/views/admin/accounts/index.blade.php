@extends('admin.layouts.app')

@section('title', 'Accounts & Billing Ledger')
@section('header_title', 'Accounts & Billing Ledger')

@section('header_actions')
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.accounts.export-excel', request()->query()) }}"
           class="inline-flex items-center gap-1.5 px-3 py-2 border border-emerald-700 bg-emerald-50 text-emerald-900 hover:bg-emerald-700 hover:text-white text-xs font-bold uppercase tracking-wider transition-colors">
            <span>Export Excel</span>
        </a>
        <a href="{{ route('admin.accounts.export-pdf', request()->query()) }}"
           class="inline-flex items-center gap-1.5 px-3 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider transition-colors">
            <span>Export PDF</span>
        </a>
        @if(auth()->user()->canEditContent())
            <a href="{{ route('admin.billing.create') }}"
               class="px-3 py-2 border border-neutral-300 text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider transition-colors bg-white">
                + New Bill
            </a>
            <a href="{{ route('admin.purchases.create') }}"
               class="px-3 py-2 border border-neutral-300 text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider transition-colors bg-white">
                + Purchase Entry
            </a>
        @endif
    </div>
@endsection

@section('content')
<div class="space-y-6">
    <!-- Overall Financial Summary KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-7 gap-3">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Income</p>
            <p class="text-lg font-black text-emerald-700 mt-1">₹{{ number_format($summary['total_income'], 2) }}</p>
            <p class="text-[10px] text-neutral-500 mt-0.5">{{ $summary['active_count'] }} active bill(s)</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Expenses</p>
            <p class="text-lg font-black text-rose-700 mt-1">₹{{ number_format($summary['total_expenses'], 2) }}</p>
            <p class="text-[10px] text-neutral-500 mt-0.5">Operating + Write-offs</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Net Balance</p>
            <p class="text-lg font-black {{ $summary['net_balance'] >= 0 ? 'text-neutral-900' : 'text-rose-700' }} mt-1">
                ₹{{ number_format($summary['net_balance'], 2) }}
            </p>
            <p class="text-[10px] text-neutral-500 mt-0.5">Income &minus; Expenses</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Purchase Value</p>
            <p class="text-lg font-black text-neutral-900 mt-1">₹{{ number_format($summary['total_purchase_value'], 2) }}</p>
            <p class="text-[10px] text-neutral-500 mt-0.5">Inventory acquisitions</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Stock Value</p>
            <p class="text-lg font-black text-blue-800 mt-1">₹{{ number_format($summary['stock_value'], 2) }}</p>
            <p class="text-[10px] text-neutral-500 mt-0.5">Inventory asset (not cash)</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Debit</p>
            <p class="text-lg font-black text-neutral-900 mt-1">₹{{ number_format($summary['total_debit'], 2) }}</p>
            <p class="text-[10px] text-neutral-500 mt-0.5">Ledger debits</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Credit</p>
            <p class="text-lg font-black text-neutral-900 mt-1">₹{{ number_format($summary['total_credit'], 2) }}</p>
            <p class="text-[10px] text-neutral-500 mt-0.5">Ledger credits</p>
        </div>
    </div>

    <!-- Payment Mode & GST Breakdown Bar -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white border border-neutral-200 p-4 flex items-center justify-between">
            <div>
                <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total GST (Incl.)</p>
                <p class="text-base font-black text-neutral-900 mt-0.5">₹{{ number_format($summary['total_gst'], 2) }}</p>
            </div>
            <div class="text-right text-[11px] text-neutral-500">
                <div>Taxable: <strong>₹{{ number_format($summary['total_taxable'], 2) }}</strong></div>
                <div>Discounts: <strong class="text-emerald-700">₹{{ number_format($summary['total_discount'], 2) }}</strong></div>
            </div>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500 mb-1">Collections by Mode</p>
            <div class="grid grid-cols-3 gap-2 text-[11px] text-neutral-700">
                <div>UPI: <strong>₹{{ number_format($summary['upi_total'], 0) }}</strong></div>
                <div>Cash: <strong>₹{{ number_format($summary['cash_total'], 0) }}</strong></div>
                <div>Card/Online: <strong>₹{{ number_format($summary['card_total'] + $summary['online_total'], 0) }}</strong></div>
            </div>
        </div>

        <div class="bg-white border border-neutral-200 p-4 flex items-center justify-between">
            <div>
                <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Cancelled Bills</p>
                <p class="text-base font-black text-rose-700 mt-0.5">{{ $summary['cancelled_count'] }}</p>
            </div>
            <div class="text-right text-[11px] text-neutral-500">
                Voided: <strong>₹{{ number_format($summary['cancelled_amount'], 2) }}</strong>
            </div>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="bg-white border border-neutral-200 p-4">
        <form method="GET" action="{{ route('admin.accounts.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <input type="hidden" name="tab" value="{{ $activeTab }}">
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

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Payment Method</label>
                <select name="payment_method"
                        class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                    <option value="">All Methods</option>
                    <option value="UPI" {{ $filters['payment_method'] === 'UPI' ? 'selected' : '' }}>UPI</option>
                    <option value="Cash" {{ $filters['payment_method'] === 'Cash' ? 'selected' : '' }}>Cash</option>
                    <option value="Card" {{ $filters['payment_method'] === 'Card' ? 'selected' : '' }}>Card</option>
                    <option value="Bank Transfer" {{ $filters['payment_method'] === 'Bank Transfer' ? 'selected' : '' }}>Bank Transfer</option>
                    <option value="Credit / Payable" {{ $filters['payment_method'] === 'Credit / Payable' ? 'selected' : '' }}>Credit / Payable</option>
                    <option value="Split" {{ $filters['payment_method'] === 'Split' ? 'selected' : '' }}>Split Payment</option>
                    <option value="Razorpay" {{ $filters['payment_method'] === 'Razorpay' ? 'selected' : '' }}>Razorpay</option>
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Category / Billing</label>
                <select name="category"
                        class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                    <option value="">All Categories</option>
                    @foreach($expenseCategories as $cat)
                        <option value="{{ $cat }}" {{ $filters['category'] === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                    @endforeach
                    <option value="Inventory Purchase" {{ $filters['category'] === 'Inventory Purchase' ? 'selected' : '' }}>Inventory Purchase</option>
                    <option value="Damaged / Lost Stock" {{ $filters['category'] === 'Damaged / Lost Stock' ? 'selected' : '' }}>Damaged / Lost Stock</option>
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Search</label>
                <input type="text" name="search" value="{{ $filters['search'] }}"
                       placeholder="Ref #, customer, description..."
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div class="flex items-center gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Filter
                </button>
                <a href="{{ route('admin.accounts.index', ['tab' => $activeTab]) }}"
                   class="px-3 py-2 border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider">
                    Reset
                </a>
            </div>
        </form>

        <div class="mt-3 pt-3 border-t border-neutral-100 flex flex-wrap items-center gap-2 text-[11px]">
            <span class="text-neutral-500 font-semibold uppercase tracking-wider mr-1">Quick Dates:</span>
            <a href="{{ route('admin.accounts.index', array_merge(request()->except(['income_page', 'expense_page', 'purchase_page', 'ledger_page', 'date_from', 'date_to']), ['date_from' => now()->toDateString(), 'date_to' => now()->toDateString()])) }}"
               class="px-2.5 py-1 border border-neutral-300 hover:bg-neutral-100 font-semibold text-neutral-700">Today</a>
            <a href="{{ route('admin.accounts.index', array_merge(request()->except(['income_page', 'expense_page', 'purchase_page', 'ledger_page', 'date_from', 'date_to']), ['date_from' => now()->startOfWeek()->toDateString(), 'date_to' => now()->toDateString()])) }}"
               class="px-2.5 py-1 border border-neutral-300 hover:bg-neutral-100 font-semibold text-neutral-700">This Week</a>
            <a href="{{ route('admin.accounts.index', array_merge(request()->except(['income_page', 'expense_page', 'purchase_page', 'ledger_page', 'date_from', 'date_to']), ['date_from' => now()->startOfMonth()->toDateString(), 'date_to' => now()->toDateString()])) }}"
               class="px-2.5 py-1 border border-neutral-300 hover:bg-neutral-100 font-semibold text-neutral-700">This Month</a>
        </div>
    </div>

    <!-- Section Tabs -->
    <div class="border-b border-neutral-200 bg-white px-4 flex flex-wrap gap-1">
        @php
            $tabs = [
                'income' => 'Income (Sales)',
                'expenses' => 'Expenses',
                'purchases' => 'Purchases',
                'ledger' => 'Debit & Credit Ledger',
                'reports' => 'Reports & Exports',
            ];
        @endphp
        @foreach($tabs as $tabKey => $tabLabel)
            <a href="{{ route('admin.accounts.index', array_merge(request()->except(['income_page', 'expense_page', 'purchase_page', 'ledger_page']), ['tab' => $tabKey])) }}"
               class="px-4 py-3 text-xs font-bold uppercase tracking-wider border-b-2 transition-colors {{ $activeTab === $tabKey ? 'border-neutral-900 text-neutral-900' : 'border-transparent text-neutral-500 hover:text-neutral-900' }}">
                {{ $tabLabel }}
            </a>
        @endforeach
    </div>

    <!-- TAB 1: INCOME -->
    @if($activeTab === 'income')
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-neutral-700">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                    <tr>
                        <th class="py-3 px-4">Date &amp; Bill #</th>
                        <th class="py-3 px-4">Customer</th>
                        <th class="py-3 px-4">Payment</th>
                        <th class="py-3 px-4 text-right">Subtotal / Disc.</th>
                        <th class="py-3 px-4 text-right">GST (Incl.)</th>
                        <th class="py-3 px-4 text-right">Grand Total</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($orders as $order)
                        <tr class="hover:bg-neutral-50/70 {{ $order->isCancelled() ? 'bg-rose-50/30 opacity-75' : '' }}">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <a href="{{ route('admin.orders.show', $order) }}" class="font-bold font-mono text-neutral-900 hover:underline block">
                                    #{{ $order->order_number }}
                                </a>
                                <span class="text-[10px] text-neutral-500">{{ $order->created_at?->format('d M Y, h:i A') }}</span>
                                <span class="inline-block mt-0.5 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider border border-neutral-200 bg-neutral-100 text-neutral-700">
                                    {{ $order->billingTypeLabel() }}
                                </span>
                                @if($order->invoice)
                                    <span class="block text-[10px] text-neutral-400 font-mono">{{ $order->invoice->invoice_number }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <span class="font-bold text-neutral-900 block">{{ $order->customer_name }}</span>
                                <span class="text-[11px] text-neutral-500">{{ $order->customer_phone }}</span>
                            </td>
                            <td class="py-3 px-4">
                                <span class="font-semibold text-neutral-900 block">{{ $order->payment_method ?: 'Razorpay' }}</span>
                                @if(is_array($order->payment_details) && count($order->payment_details) > 1)
                                    <div class="text-[10px] text-neutral-500 mt-0.5 space-y-0.5">
                                        @foreach($order->payment_details as $pSplit)
                                            <div>{{ $pSplit['method'] ?? '' }}: ₹{{ number_format((float) ($pSplit['amount'] ?? 0), 2) }}</div>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <span class="block font-semibold text-neutral-900">₹{{ number_format((float) $order->subtotal, 2) }}</span>
                                @if((float) $order->discount_amount > 0)
                                    <span class="block text-[10px] font-semibold text-emerald-700">-₹{{ number_format((float) $order->discount_amount, 2) }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <span class="font-semibold text-neutral-800">₹{{ number_format((float) $order->total_tax, 2) }}</span>
                                <span class="block text-[10px] text-neutral-400">Taxable: ₹{{ number_format((float) $order->taxable_amount, 2) }}</span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <span class="text-sm font-black text-neutral-900">₹{{ number_format((float) $order->grand_total, 2) }}</span>
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <span class="inline-block px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider border
                                    {{ $order->isCancelled()
                                        ? 'bg-rose-50 text-rose-800 border-rose-300'
                                        : 'bg-emerald-50 text-emerald-800 border-emerald-300' }}">
                                    {{ ucfirst((string) $order->order_status) }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('admin.orders.show', $order) }}"
                                       class="px-2.5 py-1 border border-neutral-300 bg-white hover:bg-neutral-100 text-[10px] font-bold uppercase tracking-wider text-neutral-800">
                                        View
                                    </a>
                                    <a href="{{ route('admin.orders.invoice', $order) }}"
                                       class="px-2.5 py-1 border border-neutral-900 bg-neutral-900 hover:bg-black text-[10px] font-bold uppercase tracking-wider text-white">
                                        PDF
                                    </a>
                                    @if(! $order->isCancelled() && auth()->user()->canEditContent())
                                        <form action="{{ route('admin.accounts.cancel', $order) }}"
                                              method="POST"
                                              onsubmit="return confirm('Cancel bill #{{ $order->order_number }} and restore stock?');"
                                              class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="px-2.5 py-1 border border-rose-200 bg-rose-50 hover:bg-rose-700 hover:text-white text-[10px] font-bold uppercase tracking-wider text-rose-700 cursor-pointer">
                                                Cancel
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-8 text-center text-neutral-400">
                                No billing or account records found for the selected filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($orders->hasPages())
            <div class="p-4 border-t border-neutral-200">
                {{ $orders->links() }}
            </div>
        @endif
    </div>
    @endif

    <!-- TAB 2: EXPENSES -->
    @if($activeTab === 'expenses')
    <div class="space-y-6">
        @if(auth()->user()->canEditContent())
        <div class="bg-white border border-neutral-200 p-5">
            <h3 class="text-xs font-bold uppercase tracking-widest text-neutral-900 mb-4 pb-2 border-b border-neutral-200">
                Record Operating Expense
            </h3>
            <form action="{{ route('admin.accounts.expenses.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @csrf
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Category *</label>
                    <select name="category" required class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                        @foreach($expenseCategories as $cat)
                            <option value="{{ $cat }}">{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="lg:col-span-2">
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Description *</label>
                    <input type="text" name="description" required placeholder="e.g. Monthly showroom electricity bill"
                           class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Amount (₹) *</label>
                    <input type="number" step="0.01" min="0.01" name="amount" required
                           class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Date *</label>
                    <input type="date" name="expense_date" value="{{ now()->toDateString() }}" required
                           class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Payment Method *</label>
                    <select name="payment_method" required class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                        <option value="Cash">Cash</option>
                        <option value="UPI">UPI</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Card">Card</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Reference # (Optional)</label>
                    <input type="text" name="reference_number" placeholder="Auto-generated if blank"
                           class="w-full px-3 py-2 text-xs font-mono border border-neutral-300 bg-white">
                </div>

                <div class="flex items-end">
                    <button type="submit"
                            class="w-full px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                        + Save Expense
                    </button>
                </div>

                <div class="lg:col-span-4">
                    <input type="text" name="notes" placeholder="Optional notes..."
                           class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                </div>
            </form>
        </div>
        @endif

        <div class="bg-white border border-neutral-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                        <tr>
                            <th class="py-3 px-4">Date &amp; Ref #</th>
                            <th class="py-3 px-4">Category &amp; Type</th>
                            <th class="py-3 px-4">Description</th>
                            <th class="py-3 px-4">Payment Method</th>
                            <th class="py-3 px-4 text-right">Amount</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-200">
                        @forelse($expenses as $exp)
                            <tr class="hover:bg-neutral-50 {{ $exp->isVoided() ? 'opacity-60 bg-rose-50/30' : '' }}">
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="font-mono font-bold text-neutral-900 block">{{ $exp->reference_number }}</span>
                                    <span class="text-[10px] text-neutral-500">{{ $exp->expense_date?->format('d M Y') }}</span>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="font-bold text-neutral-900 block">{{ $exp->category }}</span>
                                    <span class="text-[10px] uppercase tracking-wider text-neutral-500">
                                        {{ str_replace('_', ' ', $exp->expense_type) }}
                                    </span>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="text-neutral-800 block">{{ $exp->description }}</span>
                                    @if($exp->notes)
                                        <span class="text-[10px] text-neutral-400">{{ $exp->notes }}</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-neutral-700">{{ $exp->payment_method }}</td>
                                <td class="py-3 px-4 text-right font-black text-neutral-900">₹{{ number_format((float)$exp->amount, 2) }}</td>
                                <td class="py-3 px-4 text-center">
                                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase border {{ $exp->isVoided() ? 'bg-rose-50 text-rose-800 border-rose-300' : 'bg-emerald-50 text-emerald-800 border-emerald-300' }}">
                                        {{ ucfirst($exp->status) }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    @if($exp->purchase_id)
                                        <a href="{{ route('admin.purchases.show', $exp->purchase_id) }}"
                                           class="px-2.5 py-1 border border-neutral-300 bg-white hover:bg-neutral-100 text-[10px] font-bold uppercase">
                                            View Purchase
                                        </a>
                                    @elseif(! $exp->isVoided() && ! $exp->stock_adjustment_id && auth()->user()->canEditContent())
                                        <form action="{{ route('admin.accounts.expenses.void', $exp) }}" method="POST"
                                              onsubmit="return confirm('Void expense #{{ $exp->reference_number }} with a reversal entry?');" class="inline">
                                            @csrf
                                            <button type="submit"
                                                    class="px-2.5 py-1 border border-rose-200 bg-rose-50 hover:bg-rose-700 hover:text-white text-[10px] font-bold uppercase text-rose-700 cursor-pointer">
                                                Void
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-[10px] text-neutral-400">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="p-8 text-center text-neutral-400">No expenses recorded for the selected filters.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($expenses->hasPages())
                <div class="p-4 border-t border-neutral-200">{{ $expenses->links() }}</div>
            @endif
        </div>
    </div>
    @endif

    <!-- TAB 3: PURCHASES -->
    @if($activeTab === 'purchases')
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="p-4 border-b border-neutral-200 flex items-center justify-between">
            <h3 class="text-xs font-bold uppercase tracking-widest text-neutral-900">Purchase Entries</h3>
            <a href="{{ route('admin.purchases.index') }}" class="text-xs font-bold text-neutral-900 underline">
                Open Full Purchase History &rarr;
            </a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                    <tr>
                        <th class="py-3 px-4">Date &amp; Ref #</th>
                        <th class="py-3 px-4">Supplier</th>
                        <th class="py-3 px-4">Payment</th>
                        <th class="py-3 px-4 text-right">Subtotal</th>
                        <th class="py-3 px-4 text-right">Addl. Expenses</th>
                        <th class="py-3 px-4 text-right">Total Value</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($purchases as $purchase)
                        <tr class="hover:bg-neutral-50">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="font-mono font-bold text-neutral-900 block">{{ $purchase->reference_number }}</span>
                                <span class="text-[10px] text-neutral-500">{{ $purchase->purchase_date?->format('d M Y') }}</span>
                            </td>
                            <td class="py-3 px-4 font-semibold text-neutral-900">{{ $purchase->supplier_name ?: 'Direct Supplier' }}</td>
                            <td class="py-3 px-4 text-neutral-700">{{ $purchase->payment_method }}</td>
                            <td class="py-3 px-4 text-right">₹{{ number_format((float)$purchase->subtotal, 2) }}</td>
                            <td class="py-3 px-4 text-right">₹{{ number_format((float)$purchase->additional_expenses, 2) }}</td>
                            <td class="py-3 px-4 text-right font-black text-neutral-900">₹{{ number_format((float)$purchase->total_amount, 2) }}</td>
                            <td class="py-3 px-4 text-center">
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase border {{ $purchase->isCancelled() ? 'bg-rose-50 text-rose-800 border-rose-300' : 'bg-emerald-50 text-emerald-800 border-emerald-300' }}">
                                    {{ ucfirst($purchase->status) }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right">
                                <a href="{{ route('admin.purchases.show', $purchase) }}"
                                   class="px-2.5 py-1 border border-neutral-300 bg-white hover:bg-neutral-100 text-[10px] font-bold uppercase">
                                    View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-8 text-center text-neutral-400">No purchase entries found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($purchases->hasPages())
            <div class="p-4 border-t border-neutral-200">{{ $purchases->links() }}</div>
        @endif
    </div>
    @endif

    <!-- TAB 4: DEBIT & CREDIT LEDGER -->
    @if($activeTab === 'ledger')
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                    <tr>
                        <th class="py-3 px-4">Date</th>
                        <th class="py-3 px-4">Ref #</th>
                        <th class="py-3 px-4">Account</th>
                        <th class="py-3 px-4">Description</th>
                        <th class="py-3 px-4">Mode</th>
                        <th class="py-3 px-4 text-right">Debit (₹)</th>
                        <th class="py-3 px-4 text-right">Credit (₹)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($ledgerEntries as $entry)
                        <tr class="hover:bg-neutral-50 {{ $entry->is_reversal ? 'bg-amber-50/40' : '' }}">
                            <td class="py-2.5 px-4 whitespace-nowrap text-neutral-600">{{ $entry->transaction_date?->format('d M Y') }}</td>
                            <td class="py-2.5 px-4 font-mono font-bold text-neutral-900 whitespace-nowrap">{{ $entry->reference_number }}</td>
                            <td class="py-2.5 px-4">
                                <span class="font-bold text-neutral-900 block">{{ $entry->account_name }}</span>
                                <span class="text-[10px] uppercase text-neutral-400">{{ str_replace('_', ' ', $entry->source_type) }}</span>
                            </td>
                            <td class="py-2.5 px-4 text-neutral-700">{{ $entry->description }}</td>
                            <td class="py-2.5 px-4 text-neutral-600">{{ $entry->payment_method ?: '—' }}</td>
                            <td class="py-2.5 px-4 text-right font-bold text-neutral-900 whitespace-nowrap">
                                {{ (float)$entry->debit_amount > 0 ? '₹'.number_format((float)$entry->debit_amount, 2) : '—' }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-bold text-neutral-900 whitespace-nowrap">
                                {{ (float)$entry->credit_amount > 0 ? '₹'.number_format((float)$entry->credit_amount, 2) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-8 text-center text-neutral-400">No ledger transactions found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($ledgerEntries->hasPages())
            <div class="p-4 border-t border-neutral-200">{{ $ledgerEntries->links() }}</div>
        @endif
    </div>
    @endif

    <!-- TAB 5: REPORTS & EXPORTS -->
    @if($activeTab === 'reports')
    <div class="bg-white border border-neutral-200 p-5 space-y-6">
        <div>
            <h3 class="text-xs font-bold uppercase tracking-widest text-neutral-900">Downloadable Financial &amp; Stock Reports</h3>
            <p class="text-xs text-neutral-500 mt-1">All reports apply your selected date range, category, and payment filters and match the dashboard totals above.</p>
        </div>

        <form method="GET" action="{{ route('admin.accounts.reports.export') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 p-4 bg-neutral-50 border border-neutral-200">
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Report Type *</label>
                <select name="report_type" required class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    <option value="complete">Complete Accounts Report</option>
                    <option value="income">Income Report</option>
                    <option value="expenses">Expense Report</option>
                    <option value="purchases">Purchase Report</option>
                    <option value="debit_credit">Debit &amp; Credit Report</option>
                    <option value="stock_valuation">Stock Valuation Report</option>
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Payment Method</label>
                <select name="payment_method" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    <option value="">All Methods</option>
                    <option value="Cash">Cash</option>
                    <option value="UPI">UPI</option>
                    <option value="Bank Transfer">Bank Transfer</option>
                    <option value="Card">Card</option>
                    <option value="Credit / Payable">Credit / Payable</option>
                    <option value="Razorpay">Razorpay</option>
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Category</label>
                <select name="category" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    <option value="">All Categories</option>
                    @foreach($expenseCategories as $cat)
                        <option value="{{ $cat }}">{{ $cat }}</option>
                    @endforeach
                    <option value="Inventory Purchase">Inventory Purchase</option>
                    <option value="Damaged / Lost Stock">Damaged / Lost Stock</option>
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Purchase Reference</label>
                <input type="text" name="purchase_reference" value="{{ $filters['purchase_reference'] }}" placeholder="e.g. PUR-2026..."
                       class="w-full px-3 py-2 text-xs font-mono border border-neutral-300 bg-white">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Product (Purchases)</label>
                <select name="product_id" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    <option value="">All Products</option>
                    @foreach($products as $prod)
                        <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" name="format" value="pdf"
                        class="flex-1 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Download PDF
                </button>
                <button type="submit" name="format" value="xlsx"
                        class="flex-1 px-4 py-2 border border-emerald-700 bg-emerald-50 hover:bg-emerald-700 hover:text-white text-emerald-900 text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Excel (.xlsx)
                </button>
            </div>
        </form>
    </div>
    @endif
</div>
@endsection
