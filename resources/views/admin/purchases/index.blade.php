@extends('admin.layouts.app')

@section('title', 'Purchase Entry History')
@section('header_title', 'Purchase Entry History')

@section('header_actions')
    <div class="flex flex-wrap items-center gap-2">
        @if(auth()->user()->canEditContent())
            <a href="{{ route('admin.purchases.create') }}"
               class="px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider transition-colors">
                + New Purchase Entry
            </a>
        @endif
        <a href="{{ route('admin.stock.index') }}"
           class="px-3.5 py-2 border border-neutral-300 text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider bg-white">
            Back to Stock
        </a>
    </div>
@endsection

@section('content')
<div class="space-y-6">
    <!-- Summary KPIs -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Completed Purchases</p>
            <p class="text-xl font-black text-neutral-900 mt-1">{{ $summary['count'] }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Products Subtotal</p>
            <p class="text-xl font-black text-neutral-900 mt-1">₹{{ number_format($summary['subtotal'], 2) }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Additional Expenses</p>
            <p class="text-xl font-black text-amber-700 mt-1">₹{{ number_format($summary['additional_expenses'], 2) }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Purchase Value</p>
            <p class="text-xl font-black text-emerald-700 mt-1">₹{{ number_format($summary['total_amount'], 2) }}</p>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white border border-neutral-200 p-4">
        <form method="GET" action="{{ route('admin.purchases.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}"
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}"
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Product</label>
                <select name="product_id" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    <option value="">All Products</option>
                    @foreach($products as $prod)
                        <option value="{{ $prod->id }}" {{ (string)$filters['product_id'] === (string)$prod->id ? 'selected' : '' }}>
                            {{ $prod->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    <option value="">All Statuses</option>
                    <option value="completed" {{ $filters['status'] === 'completed' ? 'selected' : '' }}>Completed</option>
                    <option value="cancelled" {{ $filters['status'] === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Search</label>
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Ref #, supplier, product..."
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="flex-1 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Filter
                </button>
                <a href="{{ route('admin.purchases.index') }}" class="px-3 py-2 border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Purchase History Table -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                    <tr>
                        <th class="py-3 px-4">Ref # &amp; Date</th>
                        <th class="py-3 px-4">Supplier &amp; Payment</th>
                        <th class="py-3 px-4">Products Purchased</th>
                        <th class="py-3 px-4 text-center">Total Qty</th>
                        <th class="py-3 px-4 text-right">Addl. Expenses</th>
                        <th class="py-3 px-4 text-right">Total Amount</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($purchases as $purchase)
                        <tr class="hover:bg-neutral-50 {{ $purchase->isCancelled() ? 'bg-rose-50/30 opacity-75' : '' }}">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <a href="{{ route('admin.purchases.show', $purchase) }}" class="font-mono font-bold text-neutral-900 hover:underline block">
                                    {{ $purchase->reference_number }}
                                </a>
                                <span class="text-[10px] text-neutral-500">{{ $purchase->purchase_date?->format('d M Y') }}</span>
                            </td>
                            <td class="py-3 px-4">
                                <span class="font-bold text-neutral-900 block">{{ $purchase->supplier_name ?: 'Direct Supplier' }}</span>
                                <span class="text-[10px] text-neutral-500">{{ $purchase->payment_method }}</span>
                            </td>
                            <td class="py-3 px-4">
                                <div class="space-y-0.5 max-w-xs">
                                    @foreach($purchase->items as $item)
                                        <div class="text-[11px] text-neutral-700 truncate">
                                            <span class="font-semibold text-neutral-900">{{ $item->product_name }}</span>
                                            <span class="text-neutral-500">({{ $item->quantity }} &times; ₹{{ number_format((float)$item->unit_price, 2) }})</span>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-3 px-4 text-center font-bold text-neutral-900">
                                {{ $purchase->items->sum('quantity') }}
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <span class="font-semibold text-neutral-800">₹{{ number_format((float)$purchase->additional_expenses, 2) }}</span>
                                @if($purchase->additional_expense_notes)
                                    <span class="block text-[10px] text-neutral-400 truncate max-w-[140px]">{{ $purchase->additional_expense_notes }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <span class="text-sm font-black text-neutral-900">₹{{ number_format((float)$purchase->total_amount, 2) }}</span>
                            </td>
                            <td class="py-3 px-4 text-center">
                                <span class="inline-block px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider border {{ $purchase->isCancelled() ? 'bg-rose-50 text-rose-800 border-rose-300' : 'bg-emerald-50 text-emerald-800 border-emerald-300' }}">
                                    {{ ucfirst($purchase->status) }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('admin.purchases.show', $purchase) }}"
                                       class="px-2.5 py-1 border border-neutral-300 bg-white hover:bg-neutral-100 text-[10px] font-bold uppercase tracking-wider text-neutral-800">
                                        View
                                    </a>
                                    @if(! $purchase->isCancelled() && auth()->user()->canEditContent())
                                        <a href="{{ route('admin.purchases.edit', $purchase) }}"
                                           class="px-2.5 py-1 border border-neutral-900 bg-neutral-900 hover:bg-black text-[10px] font-bold uppercase tracking-wider text-white">
                                            Edit
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-8 text-center text-neutral-400">
                                No purchase entries recorded yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($purchases->hasPages())
            <div class="p-4 border-t border-neutral-200">{{ $purchases->links() }}</div>
        @endif
    </div>
</div>
@endsection
