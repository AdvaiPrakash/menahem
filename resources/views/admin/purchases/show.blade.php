@extends('admin.layouts.app')

@section('title', "Purchase {$purchase->purchase_number}")
@section('header_title', "Purchase Details — {$purchase->purchase_number}")

@section('header_actions')
    <a href="{{ route('admin.purchases.qr', ['purchase' => $purchase, 'mode' => 'unit']) }}"
       class="px-3.5 py-2 border border-neutral-300 bg-white text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider transition-colors">
        Print QR Labels
    </a>
    @if(auth()->user()->canEditContent())
        <a href="{{ route('admin.purchases.edit', $purchase) }}"
           class="px-3.5 py-2 border border-neutral-300 bg-white text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider transition-colors">
            Edit Purchase
        </a>
    @endif
    <a href="{{ route('admin.purchases.index') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100 transition-colors">
        &larr; All Purchases
    </a>
@endsection

@section('content')
<div class="space-y-6">
    <!-- Top Info Grid: Vendor, Purchase Summary, Payment -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <!-- Vendor Information -->
        <div class="bg-white border border-neutral-200 p-5 space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900 border-b border-neutral-200 pb-2">
                Vendor Information
            </h2>
            <dl class="space-y-2 text-xs">
                <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Vendor Name</dt>
                    <dd class="font-bold text-neutral-900 mt-0.5">{{ $purchase->vendor_name }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">GST Number</dt>
                    <dd class="text-neutral-800 mt-0.5">{{ $purchase->vendor_gst ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Phone Number</dt>
                    <dd class="text-neutral-800 mt-0.5">{{ $purchase->vendor_phone ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Address</dt>
                    <dd class="text-neutral-700 mt-0.5 whitespace-pre-line">{{ $purchase->vendor_address ?: '—' }}</dd>
                </div>
            </dl>
        </div>

        <!-- Purchase Information -->
        <div class="bg-white border border-neutral-200 p-5 space-y-3">
            <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900 border-b border-neutral-200 pb-2">
                Purchase Information
            </h2>
            <dl class="space-y-2 text-xs">
                <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Purchase Reference / ID</dt>
                    <dd class="font-bold text-neutral-900 mt-0.5">{{ $purchase->purchase_number }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Purchase Date</dt>
                    <dd class="text-neutral-800 mt-0.5">{{ $purchase->purchase_date?->format('d M Y') }}</dd>
                </div>
                <div>
                    <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Recorded By</dt>
                    <dd class="text-neutral-800 mt-0.5">
                        {{ $purchase->creator?->name ?? 'System' }}
                        <span class="text-neutral-400">({{ $purchase->created_at?->format('d M Y, h:i A') }})</span>
                    </dd>
                </div>
                @if($purchase->notes)
                    <div>
                        <dt class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Notes</dt>
                        <dd class="text-neutral-700 mt-0.5">{{ $purchase->notes }}</dd>
                    </div>
                @endif
            </dl>
        </div>

        <!-- Payment Information -->
        <div class="bg-white border border-neutral-200 p-5 space-y-3">
            @php $paymentStatus = $purchase->paymentStatus(); @endphp
            <div class="flex items-center justify-between border-b border-neutral-200 pb-2">
                <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">
                    Payment Information
                </h2>
                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider
                    {{ $paymentStatus === 'Paid' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : ($paymentStatus === 'Partial' ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-rose-50 text-rose-800 border border-rose-200') }}">
                    {{ $paymentStatus }}
                </span>
            </div>
            <dl class="space-y-2.5 text-xs">
                <div class="flex items-center justify-between">
                    <dt class="text-neutral-500 font-semibold">Payment Method</dt>
                    <dd class="font-bold text-neutral-900">{{ $purchase->payment_method }}</dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-neutral-500 font-semibold">Total Purchase Amount</dt>
                    <dd class="font-black text-neutral-900 text-sm">₹{{ number_format($purchase->total_amount, 2) }}</dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt class="text-neutral-500 font-semibold">Amount Paid</dt>
                    <dd class="font-bold text-emerald-700">₹{{ number_format($purchase->amount_paid, 2) }}</dd>
                </div>
                <div class="flex items-center justify-between pt-2 border-t border-neutral-200">
                    <dt class="font-bold uppercase tracking-wider text-neutral-700">Balance Amount</dt>
                    <dd class="font-black text-sm {{ $purchase->balance_amount > 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                        ₹{{ number_format($purchase->balance_amount, 2) }}
                    </dd>
                </div>
            </dl>
        </div>
    </div>

    <!-- Purchased Products & QR Codes -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-neutral-200 bg-neutral-50 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Purchased Products &amp; Identification QR Codes</h2>
                <p class="text-[11px] text-neutral-500 mt-0.5">Each product has a permanent Product ID and individual physical unit QR codes.</p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.purchases.qr', ['purchase' => $purchase, 'mode' => 'product']) }}"
                   class="px-3 py-1.5 border border-neutral-300 bg-white hover:bg-neutral-100 text-neutral-800 text-[11px] font-bold uppercase tracking-wider">
                    Print Product QRs
                </a>
                <a href="{{ route('admin.purchases.qr', ['purchase' => $purchase, 'mode' => 'unit']) }}"
                   class="px-3 py-1.5 bg-neutral-900 hover:bg-black text-white text-[11px] font-bold uppercase tracking-wider">
                    Print Unit QRs ({{ $purchase->units->count() }})
                </a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-neutral-200 bg-neutral-50/70 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                        <th class="py-3 px-4">Product</th>
                        <th class="py-3 px-4">Product Details</th>
                        <th class="py-3 px-4 text-right">Cost Price</th>
                        <th class="py-3 px-4 text-center">Qty Purchased</th>
                        <th class="py-3 px-4 text-right">Product Total</th>
                        <th class="py-3 px-4 text-center">Current Stock</th>
                        <th class="py-3 px-4 text-center">Product QR</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 text-xs">
                    @foreach($purchase->items as $item)
                        <tr>
                            <td class="py-3 px-4">
                                <p class="font-bold text-neutral-900">{{ $item->product_name }}</p>
                                @if($item->product)
                                    <p class="text-[11px] text-neutral-500">
                                        ID: <span class="font-mono font-semibold text-neutral-700">{{ $item->product->unique_code }}</span>
                                        @if($item->product->sku)
                                            &bull; SKU: {{ $item->product->sku }}
                                        @endif
                                    </p>
                                    <p class="text-[10px] text-neutral-400">
                                        Unit IDs generated: {{ $item->units->count() }}
                                    </p>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-neutral-700">{{ $item->product_details ?: '—' }}</td>
                            <td class="py-3 px-4 text-right font-semibold text-neutral-900">₹{{ number_format($item->cost_price, 2) }}</td>
                            <td class="py-3 px-4 text-center font-bold text-neutral-900">{{ $item->quantity }}</td>
                            <td class="py-3 px-4 text-right font-bold text-neutral-900">₹{{ number_format($item->total_cost, 2) }}</td>
                            <td class="py-3 px-4 text-center">
                                @if($item->product)
                                    <span class="px-2 py-0.5 bg-neutral-100 border border-neutral-300 font-bold text-neutral-900">
                                        {{ $item->product->stock_quantity }}
                                    </span>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                @if($item->product && isset($productQrSvgs[$item->product->id]))
                                    <div class="flex flex-col items-center gap-1">
                                        <a href="{{ route('admin.qr.resolve', ['code' => $item->product->unique_code]) }}"
                                           title="Open Product QR Record"
                                           class="border border-neutral-200 p-1 bg-white inline-block">
                                            {!! $productQrSvgs[$item->product->id] !!}
                                        </a>
                                        <a href="{{ route('admin.products.qr', $item->product) }}"
                                           class="text-[10px] font-bold uppercase tracking-wider text-neutral-600 hover:text-neutral-900 underline">
                                            Print QR
                                        </a>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-neutral-300 bg-neutral-50 text-xs">
                        <td colspan="3" class="py-3 px-4 font-bold uppercase tracking-wider text-neutral-700">Overall Purchase Total</td>
                        <td class="py-3 px-4 text-center font-bold text-neutral-900">{{ $purchase->items->sum('quantity') }}</td>
                        <td class="py-3 px-4 text-right font-black text-sm text-neutral-900">₹{{ number_format($purchase->total_amount, 2) }}</td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Stock Information / Audit Trail -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-neutral-200 bg-neutral-50 flex items-center justify-between">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Stock-In &amp; Audit History</h2>
                <p class="text-[11px] text-neutral-500 mt-0.5">Stock movements automatically recorded for this purchase.</p>
            </div>
            <a href="{{ route('admin.stock.movements') }}" class="text-xs font-bold text-neutral-800 hover:underline">
                Full Stock Ledger &rarr;
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-neutral-200 bg-neutral-50/70 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                        <th class="py-2.5 px-4">Date &amp; Time</th>
                        <th class="py-2.5 px-4">Product</th>
                        <th class="py-2.5 px-4">Movement</th>
                        <th class="py-2.5 px-4 text-center">Previous</th>
                        <th class="py-2.5 px-4 text-center">Change</th>
                        <th class="py-2.5 px-4 text-center">Updated Stock</th>
                        <th class="py-2.5 px-4">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200 text-xs">
                    @forelse($purchase->stockMovements as $movement)
                        <tr>
                            <td class="py-2.5 px-4 text-neutral-600 whitespace-nowrap">{{ $movement->created_at?->format('d M Y, h:i A') }}</td>
                            <td class="py-2.5 px-4 font-semibold text-neutral-900">{{ $movement->product?->name ?? 'Deleted Product' }}</td>
                            <td class="py-2.5 px-4">
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-neutral-100 border border-neutral-300 text-neutral-800">
                                    {{ $movement->movementTypeLabel() }}
                                </span>
                            </td>
                            <td class="py-2.5 px-4 text-center text-neutral-600">{{ $movement->previous_quantity }}</td>
                            <td class="py-2.5 px-4 text-center font-bold {{ $movement->quantity_changed >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ $movement->quantity_changed >= 0 ? '+' . $movement->quantity_changed : $movement->quantity_changed }}
                            </td>
                            <td class="py-2.5 px-4 text-center font-bold text-neutral-900">{{ $movement->updated_quantity }}</td>
                            <td class="py-2.5 px-4 text-neutral-600">{{ $movement->reason }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-6 text-center text-neutral-500">No stock movements recorded for this purchase.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
