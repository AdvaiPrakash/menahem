@extends('admin.layouts.app')

@section('title', 'Purchases')
@section('header_title', 'Purchases')

@section('content')
<div class="space-y-6">
    <!-- Summary KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Purchases</p>
            <p class="text-xl font-black text-neutral-900 mt-1">{{ $totalPurchases }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Recorded entries</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Purchase Value</p>
            <p class="text-xl font-black text-neutral-900 mt-1">₹{{ number_format($totalAmount, 2) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">All vendor bills</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Amount Paid</p>
            <p class="text-xl font-black text-emerald-700 mt-1">₹{{ number_format($totalPaid, 2) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Settled to vendors</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Balance Due</p>
            <p class="text-xl font-black {{ $totalBalance > 0 ? 'text-rose-700' : 'text-neutral-900' }} mt-1">₹{{ number_format($totalBalance, 2) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Payable to vendors</p>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white border border-neutral-200 p-4">
        <form action="{{ route('admin.purchases.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div class="lg:col-span-2">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Search</label>
                <input type="text"
                       name="search"
                       value="{{ $search }}"
                       placeholder="Purchase ID, vendor name, phone, GST..."
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Payment Status</label>
                <select name="payment_status" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                    <option value="">All Statuses</option>
                    <option value="paid" @selected($paymentStatus === 'paid')>Paid</option>
                    <option value="partial" @selected($paymentStatus === 'partial')>Partial</option>
                    <option value="unpaid" @selected($paymentStatus === 'unpaid')>Unpaid</option>
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">From Date</label>
                <input type="date" name="from_date" value="{{ $fromDate }}" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">To Date</label>
                <input type="date" name="to_date" value="{{ $toDate }}" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Filter
                </button>
                @if($search || $paymentStatus || $fromDate || $toDate)
                    <a href="{{ route('admin.purchases.index') }}" class="px-3 py-2 border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-semibold uppercase tracking-wider">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Purchase List Table -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-neutral-200 bg-neutral-50 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                        <th class="py-3 px-4">Purchase ID</th>
                        <th class="py-3 px-4">Vendor Name</th>
                        <th class="py-3 px-4">Purchase Date</th>
                        <th class="py-3 px-4">Items</th>
                        <th class="py-3 px-4 text-right">Total Amount</th>
                        <th class="py-3 px-4 text-right">Amount Paid</th>
                        <th class="py-3 px-4 text-right">Balance</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 text-xs">
                    @forelse($purchases as $purchase)
                        @php $status = $purchase->paymentStatus(); @endphp
                        <tr class="hover:bg-neutral-50 transition-colors">
                            <td class="py-3 px-4 font-bold text-neutral-900">
                                <a href="{{ route('admin.purchases.show', $purchase) }}" class="hover:underline">
                                    {{ $purchase->purchase_number }}
                                </a>
                            </td>
                            <td class="py-3 px-4">
                                <p class="font-semibold text-neutral-900">{{ $purchase->vendor_name }}</p>
                                @if($purchase->vendor_phone)
                                    <p class="text-[11px] text-neutral-500">{{ $purchase->vendor_phone }}</p>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-neutral-700">{{ $purchase->purchase_date?->format('d M Y') }}</td>
                            <td class="py-3 px-4 text-neutral-700">{{ $purchase->items_count }}</td>
                            <td class="py-3 px-4 text-right font-bold text-neutral-900">₹{{ number_format($purchase->total_amount, 2) }}</td>
                            <td class="py-3 px-4 text-right font-semibold text-emerald-700">₹{{ number_format($purchase->amount_paid, 2) }}</td>
                            <td class="py-3 px-4 text-right font-bold {{ $purchase->balance_amount > 0 ? 'text-rose-700' : 'text-neutral-500' }}">
                                ₹{{ number_format($purchase->balance_amount, 2) }}
                            </td>
                            <td class="py-3 px-4">
                                <span class="inline-block px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider
                                    {{ $status === 'Paid' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : ($status === 'Partial' ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-rose-50 text-rose-800 border border-rose-200') }}">
                                    {{ $status }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right space-x-1 whitespace-nowrap">
                                <a href="{{ route('admin.purchases.show', $purchase) }}"
                                   class="inline-block px-2.5 py-1 bg-neutral-900 hover:bg-black text-white text-[11px] font-bold uppercase tracking-wider">
                                    View
                                </a>
                                @if(auth()->user()->canEditContent())
                                    <a href="{{ route('admin.purchases.edit', $purchase) }}"
                                       class="inline-block px-2.5 py-1 border border-neutral-300 bg-white hover:bg-neutral-100 text-neutral-800 text-[11px] font-bold uppercase tracking-wider">
                                        Edit
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-12 text-center text-neutral-500">
                                <p class="font-semibold">No purchase entries recorded yet.</p>
                                @if(auth()->user()->canEditContent())
                                    <a href="{{ route('admin.purchases.create') }}" class="inline-block mt-3 px-4 py-2 bg-neutral-900 text-white text-xs font-bold uppercase tracking-wider">
                                        + Create First Purchase Entry
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Mobile Card List -->
        <div class="md:hidden divide-y divide-neutral-200">
            @forelse($purchases as $purchase)
                @php $status = $purchase->paymentStatus(); @endphp
                <div class="p-4 space-y-2.5">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <p class="text-xs font-bold text-neutral-900">{{ $purchase->purchase_number }}</p>
                            <p class="text-xs font-semibold text-neutral-700">{{ $purchase->vendor_name }}</p>
                            <p class="text-[11px] text-neutral-500">{{ $purchase->purchase_date?->format('d M Y') }}</p>
                        </div>
                        <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider
                            {{ $status === 'Paid' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : ($status === 'Partial' ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-rose-50 text-rose-800 border border-rose-200') }}">
                            {{ $status }}
                        </span>
                    </div>
                    <div class="grid grid-cols-3 gap-2 text-xs bg-neutral-50 p-2.5 border border-neutral-200">
                        <div>
                            <span class="text-[10px] text-neutral-500 block">Total</span>
                            <strong>₹{{ number_format($purchase->total_amount, 2) }}</strong>
                        </div>
                        <div>
                            <span class="text-[10px] text-neutral-500 block">Paid</span>
                            <strong class="text-emerald-700">₹{{ number_format($purchase->amount_paid, 2) }}</strong>
                        </div>
                        <div>
                            <span class="text-[10px] text-neutral-500 block">Balance</span>
                            <strong class="{{ $purchase->balance_amount > 0 ? 'text-rose-700' : '' }}">₹{{ number_format($purchase->balance_amount, 2) }}</strong>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('admin.purchases.show', $purchase) }}" class="flex-1 text-center py-2 bg-neutral-900 text-white text-xs font-bold uppercase tracking-wider">
                            View Details
                        </a>
                        @if(auth()->user()->canEditContent())
                            <a href="{{ route('admin.purchases.edit', $purchase) }}" class="px-3 py-2 border border-neutral-300 text-neutral-800 text-xs font-bold uppercase tracking-wider">
                                Edit
                            </a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-xs text-neutral-500">No purchase entries recorded yet.</div>
            @endforelse
        </div>
    </div>

    @if($purchases->hasPages())
        <div>{{ $purchases->links() }}</div>
    @endif
</div>
@endsection
