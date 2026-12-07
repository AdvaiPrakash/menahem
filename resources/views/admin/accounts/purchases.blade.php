@extends('admin.layouts.app')

@section('title', 'Accounts — Purchase Ledger')
@section('header_title', 'Accounts — Purchase Ledger')

@section('header_actions')
    <a href="{{ route('admin.accounts.purchases.export-excel', request()->query()) }}"
       class="inline-flex items-center gap-1.5 px-3.5 py-2 border border-emerald-700 bg-emerald-50 text-emerald-900 hover:bg-emerald-700 hover:text-white text-xs font-bold uppercase tracking-wider transition-colors">
        <span>Export Excel</span>
    </a>
    <a href="{{ route('admin.accounts.purchases.export-pdf', request()->query()) }}"
       class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider transition-colors">
        <span>Export PDF</span>
    </a>
    @if(auth()->user()->canEditContent())
        <a href="{{ route('admin.purchases.create') }}"
           class="px-3.5 py-2 border border-neutral-300 text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider transition-colors">
            + New Purchase
        </a>
    @endif
@endsection

@section('content')
<div class="space-y-6">
    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Purchases</p>
            <p class="text-xl font-black text-neutral-900 mt-1">₹{{ number_format($summary['total_amount'], 2) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">{{ $summary['total_count'] }} purchase record(s)</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Paid</p>
            <p class="text-xl font-black text-emerald-700 mt-1">₹{{ number_format($summary['total_paid'], 2) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Settled to vendors</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Balance Due</p>
            <p class="text-xl font-black {{ $summary['balance_due'] > 0 ? 'text-rose-700' : 'text-neutral-900' }} mt-1">₹{{ number_format($summary['balance_due'], 2) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">{{ $summary['pending_count'] }} open balance(s)</p>
        </div>

        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Paid Mode Breakdown</p>
            <div class="mt-1 space-y-0.5 text-[11px] text-neutral-700">
                <div class="flex justify-between"><span>Cash:</span><strong>₹{{ number_format($summary['cash_total'], 0) }}</strong></div>
                <div class="flex justify-between"><span>UPI:</span><strong>₹{{ number_format($summary['upi_total'], 0) }}</strong></div>
                <div class="flex justify-between"><span>Card / Bank:</span><strong>₹{{ number_format($summary['other_total'], 0) }}</strong></div>
            </div>
        </div>

        <div class="bg-white border border-neutral-200 p-4 col-span-2 lg:col-span-1">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Discounts &amp; Tax</p>
            <p class="text-sm font-bold text-neutral-900 mt-1">Tax: ₹{{ number_format($summary['total_tax'], 2) }}</p>
            <p class="text-[11px] text-emerald-700 mt-0.5">Disc: ₹{{ number_format($summary['total_discount'], 2) }}</p>
        </div>
    </div>

    <!-- Filters Bar -->
    <div class="bg-white border border-neutral-200 p-4">
        <form method="GET" action="{{ route('admin.accounts.purchases') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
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
                    <option value="Cash" {{ $filters['payment_method'] === 'Cash' ? 'selected' : '' }}>Cash</option>
                    <option value="UPI" {{ $filters['payment_method'] === 'UPI' ? 'selected' : '' }}>UPI</option>
                    <option value="Card" {{ $filters['payment_method'] === 'Card' ? 'selected' : '' }}>Card</option>
                    <option value="Bank Transfer" {{ $filters['payment_method'] === 'Bank Transfer' ? 'selected' : '' }}>Bank Transfer</option>
                    <option value="Split" {{ $filters['payment_method'] === 'Split' ? 'selected' : '' }}>Split Payment</option>
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Payment Status</label>
                <select name="payment_status"
                        class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                    <option value="">All Statuses</option>
                    <option value="paid" {{ $filters['payment_status'] === 'paid' ? 'selected' : '' }}>Paid</option>
                    <option value="partial" {{ $filters['payment_status'] === 'partial' ? 'selected' : '' }}>Partial</option>
                    <option value="pending" {{ $filters['payment_status'] === 'pending' ? 'selected' : '' }}>Pending</option>
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Search</label>
                <input type="text" name="search" value="{{ $filters['search'] }}"
                       placeholder="Purchase #, vendor, invoice..."
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div class="flex items-center gap-2">
                <button type="submit"
                        class="flex-1 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Filter
                </button>
                @if(request()->hasAny(['date_from', 'date_to', 'payment_method', 'payment_status', 'search']))
                    <a href="{{ route('admin.accounts.purchases') }}"
                       class="px-3 py-2 border border-neutral-300 text-xs font-semibold text-neutral-700 hover:bg-neutral-100">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Purchase Ledger Table -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-neutral-200 bg-neutral-50 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                        <th class="px-4 py-3">Purchase Date</th>
                        <th class="px-4 py-3">Purchase #</th>
                        <th class="px-4 py-3">Vendor Name</th>
                        <th class="px-4 py-3">Payment Method</th>
                        <th class="px-4 py-3 text-right">Total Amount</th>
                        <th class="px-4 py-3 text-right">Total Paid</th>
                        <th class="px-4 py-3 text-right">Balance Due</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Details</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100 text-xs">
                    @forelse($purchases as $purchase)
                        <tr class="hover:bg-neutral-50/70 transition-colors">
                            <td class="px-4 py-3 text-neutral-600 whitespace-nowrap">
                                {{ $purchase->purchase_date?->format('d M Y') }}
                            </td>
                            <td class="px-4 py-3 font-bold text-neutral-900 whitespace-nowrap">
                                <a href="{{ route('admin.purchases.show', $purchase) }}" class="hover:underline">
                                    {{ $purchase->purchase_number }}
                                </a>
                                @if($purchase->invoice_number)
                                    <p class="text-[10px] font-normal text-neutral-500">Inv: {{ $purchase->invoice_number }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-neutral-900">{{ $purchase->supplier_name }}</p>
                                @if($purchase->supplier_phone)
                                    <p class="text-[11px] text-neutral-500">{{ $purchase->supplier_phone }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-neutral-700">
                                @if($purchase->is_split_payment && $purchase->payments->count() > 0)
                                    <span class="font-semibold text-neutral-900">Split</span>
                                    <p class="text-[10px] text-neutral-500">
                                        {{ $purchase->payments->map(fn ($p) => $p->payment_method.' ₹'.number_format((float) $p->amount, 0))->implode(' + ') }}
                                    </p>
                                @else
                                    <span>{{ $purchase->payment_method }}</span>
                                    @if($purchase->payment_reference)
                                        <p class="text-[10px] text-neutral-500">Ref: {{ $purchase->payment_reference }}</p>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-neutral-900 whitespace-nowrap">
                                ₹{{ number_format((float) $purchase->total_amount, 2) }}
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-emerald-700 whitespace-nowrap">
                                ₹{{ number_format((float) $purchase->total_paid, 2) }}
                            </td>
                            <td class="px-4 py-3 text-right font-bold {{ (float) $purchase->balance_due > 0 ? 'text-rose-700' : 'text-neutral-500' }} whitespace-nowrap">
                                ₹{{ number_format((float) $purchase->balance_due, 2) }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @php
                                    $badgeClass = match($purchase->payment_status) {
                                        'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                        'partial' => 'bg-amber-50 text-amber-700 border-amber-200',
                                        default => 'bg-rose-50 text-rose-700 border-rose-200',
                                    };
                                @endphp
                                <span class="inline-block px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider border {{ $badgeClass }}">
                                    {{ $purchase->payment_status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <a href="{{ route('admin.purchases.show', $purchase) }}"
                                   class="px-2.5 py-1 border border-neutral-300 text-[11px] font-semibold text-neutral-700 hover:bg-neutral-100 transition-colors">
                                    View
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-10 text-center text-neutral-500">
                                No purchase ledger records match your filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($purchases->hasPages())
            <div class="px-4 py-3 border-t border-neutral-200 bg-neutral-50">
                {{ $purchases->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
