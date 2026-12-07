@extends('admin.layouts.app')

@section('title', 'Purchase Entry #' . $purchase->reference_number)
@section('header_title', 'Purchase Entry #' . $purchase->reference_number)

@section('header_actions')
    <div class="flex flex-wrap items-center gap-2">
        @if(! $purchase->isCancelled() && auth()->user()->canEditContent())
            <a href="{{ route('admin.purchases.edit', $purchase) }}"
               class="px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider">
                Edit Purchase
            </a>
        @endif
        <a href="{{ route('admin.purchases.index') }}"
           class="px-3.5 py-2 border border-neutral-300 text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider bg-white">
            Back to Purchase History
        </a>
    </div>
@endsection

@section('content')
<div class="space-y-6">
    <!-- Summary Header -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Reference #</p>
            <p class="text-sm font-mono font-black text-neutral-900 mt-1">{{ $purchase->reference_number }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">{{ $purchase->purchase_date?->format('d M Y') }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Supplier &amp; Mode</p>
            <p class="text-sm font-bold text-neutral-900 mt-1">{{ $purchase->supplier_name ?: 'Direct Supplier' }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">{{ $purchase->payment_method }} ({{ ucfirst($purchase->payment_status) }})</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Products Subtotal</p>
            <p class="text-lg font-black text-neutral-900 mt-1">₹{{ number_format((float)$purchase->subtotal, 2) }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Addl. Expenses</p>
            <p class="text-lg font-black text-amber-700 mt-1">₹{{ number_format((float)$purchase->additional_expenses, 2) }}</p>
            @if($purchase->additional_expense_notes)
                <p class="text-[10px] text-neutral-500 mt-0.5">{{ $purchase->additional_expense_notes }}</p>
            @endif
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Value &amp; Status</p>
            <p class="text-lg font-black text-emerald-700 mt-1">₹{{ number_format((float)$purchase->total_amount, 2) }}</p>
            <span class="inline-block mt-1 px-2 py-0.5 text-[10px] font-bold uppercase border {{ $purchase->isCancelled() ? 'bg-rose-50 text-rose-800 border-rose-300' : 'bg-emerald-50 text-emerald-800 border-emerald-300' }}">
                {{ ucfirst($purchase->status) }}
            </span>
        </div>
    </div>

    <!-- Items Table -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="p-4 border-b border-neutral-200">
            <h3 class="text-xs font-bold uppercase tracking-widest text-neutral-900">Purchased Products</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                    <tr>
                        <th class="py-3 px-4">Product</th>
                        <th class="py-3 px-4">SKU</th>
                        <th class="py-3 px-4 text-center">Quantity</th>
                        <th class="py-3 px-4 text-right">Unit Price</th>
                        <th class="py-3 px-4 text-right">Line Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @foreach($purchase->items as $item)
                        <tr>
                            <td class="py-3 px-4 font-bold text-neutral-900">{{ $item->product_name }}</td>
                            <td class="py-3 px-4 font-mono text-neutral-500">{{ $item->product_sku ?: '—' }}</td>
                            <td class="py-3 px-4 text-center font-bold">{{ $item->quantity }}</td>
                            <td class="py-3 px-4 text-right">₹{{ number_format((float)$item->unit_price, 2) }}</td>
                            <td class="py-3 px-4 text-right font-bold text-neutral-900">₹{{ number_format((float)$item->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Accounting Impact -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="p-4 border-b border-neutral-200">
            <h3 class="text-xs font-bold uppercase tracking-widest text-neutral-900">Accounting Debit &amp; Credit Trail</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                    <tr>
                        <th class="py-3 px-4">Date</th>
                        <th class="py-3 px-4">Ref #</th>
                        <th class="py-3 px-4">Account</th>
                        <th class="py-3 px-4">Description</th>
                        <th class="py-3 px-4 text-right">Debit (₹)</th>
                        <th class="py-3 px-4 text-right">Credit (₹)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($ledgerEntries as $entry)
                        <tr class="{{ $entry->is_reversal ? 'bg-amber-50/40' : '' }}">
                            <td class="py-2.5 px-4 whitespace-nowrap">{{ $entry->transaction_date?->format('d M Y') }}</td>
                            <td class="py-2.5 px-4 font-mono">{{ $entry->reference_number }}</td>
                            <td class="py-2.5 px-4 font-semibold">{{ $entry->account_name }}</td>
                            <td class="py-2.5 px-4 text-neutral-600">{{ $entry->description }}</td>
                            <td class="py-2.5 px-4 text-right font-bold text-neutral-900">
                                {{ (float)$entry->debit_amount > 0 ? '₹'.number_format((float)$entry->debit_amount, 2) : '—' }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-bold text-neutral-900">
                                {{ (float)$entry->credit_amount > 0 ? '₹'.number_format((float)$entry->credit_amount, 2) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 text-center text-neutral-400">No accounting entries found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if(! $purchase->isCancelled() && auth()->user()->canEditContent())
        <!-- Cancel / Reversal Box -->
        <div class="bg-white border border-rose-200 p-5">
            <h3 class="text-xs font-bold uppercase tracking-widest text-rose-800 mb-2">Cancel / Reverse Purchase Entry</h3>
            <p class="text-xs text-neutral-600 mb-3">Cancelling a purchase deducts the purchased stock and posts a reversal entry in Accounts.</p>
            <form action="{{ route('admin.purchases.cancel', $purchase) }}" method="POST"
                  onsubmit="return confirm('Cancel purchase #{{ $purchase->reference_number }} and reverse stock & accounts?');"
                  class="flex flex-col sm:flex-row gap-3">
                @csrf
                <input type="text" name="cancellation_reason" required placeholder="Reason for cancellation or supplier return..."
                       class="flex-1 px-3 py-2 text-xs border border-rose-300 bg-white">
                <button type="submit"
                        class="px-4 py-2 bg-rose-700 hover:bg-rose-800 text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Cancel &amp; Reverse Purchase
                </button>
            </form>
        </div>
    @endif
</div>
@endsection
