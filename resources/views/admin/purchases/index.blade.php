@extends('admin.layouts.app')

@section('title', 'Purchase Record')
@section('header_title', 'Purchase Record')

@section('header_actions')
    <a href="{{ route('admin.accounts.purchases') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100 transition-colors">
        Purchase Ledger
    </a>
    @if(auth()->user()->canEditContent())
        <a href="{{ route('admin.purchases.create') }}"
           class="px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider transition-colors">
            + New Purchase
        </a>
    @endif
@endsection

@section('content')
<div class="space-y-5">
    <!-- Summary Cards -->
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Total Purchases</p>
            <p class="text-xl font-bold text-neutral-900 mt-1">{{ number_format($summary['total_count']) }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Total Purchase Value</p>
            <p class="text-xl font-bold text-neutral-900 mt-1">₹{{ number_format($summary['total_spend'], 2) }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Total Paid</p>
            <p class="text-xl font-bold text-emerald-700 mt-1">₹{{ number_format($summary['total_paid'], 2) }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Balance Due</p>
            <p class="text-xl font-bold {{ $summary['balance_due'] > 0 ? 'text-rose-700' : 'text-neutral-900' }} mt-1">₹{{ number_format($summary['balance_due'], 2) }}</p>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('admin.purchases.index') }}" class="bg-white border border-neutral-200 p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[220px]">
            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Search</label>
            <input type="text"
                   name="search"
                   value="{{ request('search') }}"
                   placeholder="Purchase #, vendor, invoice # or phone..."
                   class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
        </div>
        <div class="w-44">
            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Payment Status</label>
            <select name="payment_status" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                <option value="">All Statuses</option>
                <option value="paid" {{ request('payment_status') === 'paid' ? 'selected' : '' }}>Paid</option>
                <option value="partial" {{ request('payment_status') === 'partial' ? 'selected' : '' }}>Partial</option>
                <option value="pending" {{ request('payment_status') === 'pending' ? 'selected' : '' }}>Pending</option>
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                Filter
            </button>
            @if(request()->hasAny(['search', 'payment_status']))
                <a href="{{ route('admin.purchases.index') }}" class="px-3 py-2 border border-neutral-300 text-xs font-semibold text-neutral-700 hover:bg-neutral-100">
                    Reset
                </a>
            @endif
        </div>
    </form>

    <!-- Purchase Records Table -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-neutral-200 bg-neutral-50 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                        <th class="px-4 py-3">Purchase #</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Vendor</th>
                        <th class="px-4 py-3 text-center">Items</th>
                        <th class="px-4 py-3">Payment</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-right">Paid</th>
                        <th class="px-4 py-3 text-right">Balance Due</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100 text-xs">
                    @forelse($purchases as $purchase)
                        <tr class="hover:bg-neutral-50/70 transition-colors">
                            <td class="px-4 py-3 font-bold text-neutral-900 whitespace-nowrap">
                                <a href="{{ route('admin.purchases.show', $purchase) }}" class="hover:underline">
                                    {{ $purchase->purchase_number }}
                                </a>
                                @if($purchase->invoice_number)
                                    <p class="text-[10px] font-normal text-neutral-500">Inv: {{ $purchase->invoice_number }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-neutral-600 whitespace-nowrap">
                                {{ $purchase->purchase_date->format('d M Y') }}
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-semibold text-neutral-900">{{ $purchase->supplier_name }}</p>
                                @if($purchase->supplier_phone)
                                    <p class="text-[11px] text-neutral-500">{{ $purchase->supplier_phone }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center text-neutral-700 font-semibold">
                                {{ $purchase->items_count }}
                            </td>
                            <td class="px-4 py-3 text-neutral-700">
                                @if($purchase->is_split_payment && $purchase->relationLoaded('payments') && $purchase->payments->count() > 0)
                                    <span class="font-semibold text-neutral-900">Split</span>
                                    <p class="text-[10px] text-neutral-500">
                                        {{ $purchase->payments->map(fn ($p) => $p->payment_method.' ₹'.number_format((float) $p->amount, 0))->implode(' + ') }}
                                    </p>
                                @else
                                    <span>{{ $purchase->payment_method }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-bold text-neutral-900 whitespace-nowrap">
                                ₹{{ number_format((float) $purchase->total_amount, 2) }}
                            </td>
                            @php
                                $rowPaid = $purchase->total_paid ?? ($purchase->payment_status === 'paid' ? $purchase->total_amount : 0);
                                $rowBalance = $purchase->balance_due ?? max(0, (float) $purchase->total_amount - (float) $rowPaid);
                            @endphp
                            <td class="px-4 py-3 text-right font-semibold text-emerald-700 whitespace-nowrap">
                                ₹{{ number_format((float) $rowPaid, 2) }}
                            </td>
                            <td class="px-4 py-3 text-right font-bold {{ (float) $rowBalance > 0 ? 'text-rose-700' : 'text-neutral-500' }} whitespace-nowrap">
                                ₹{{ number_format((float) $rowBalance, 2) }}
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
                            <td colspan="10" class="px-4 py-10 text-center text-neutral-500">
                                No purchase records found.
                                @if(auth()->user()->canEditContent())
                                    <a href="{{ route('admin.purchases.create') }}" class="text-neutral-900 font-bold underline ml-1">Add your first purchase</a>
                                @endif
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
