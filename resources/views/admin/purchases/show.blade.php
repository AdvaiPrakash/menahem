@extends('admin.layouts.app')

@section('title', 'Purchase ' . $purchase->purchase_number)
@section('header_title', 'Purchase Record: ' . $purchase->purchase_number)

@section('header_actions')
    <a href="{{ route('admin.accounts.purchases') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100 transition-colors">
        Purchase Ledger
    </a>
    <a href="{{ route('admin.purchases.index') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100 transition-colors">
        &larr; Purchase Records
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
    @if($errors->any())
        <div class="p-3 bg-rose-50 border border-rose-300 text-rose-800 text-xs font-semibold">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="bg-white border border-neutral-200 p-4 space-y-1.5">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Vendor Details</p>
            <p class="text-sm font-bold text-neutral-900">{{ $purchase->supplier_name }}</p>
            @if($purchase->supplier_phone)
                <p class="text-xs text-neutral-600">Phone: {{ $purchase->supplier_phone }}</p>
            @endif
            @if($purchase->supplier_email)
                <p class="text-xs text-neutral-600">Email: {{ $purchase->supplier_email }}</p>
            @endif
            @if($purchase->vendor_gstin)
                <p class="text-xs text-neutral-600">GSTIN: {{ $purchase->vendor_gstin }}</p>
            @endif
        </div>

        <div class="bg-white border border-neutral-200 p-4 space-y-1.5 text-xs">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Bill Details</p>
            <p><span class="text-neutral-500">Purchase Date:</span> <span class="font-semibold text-neutral-900">{{ $purchase->purchase_date->format('d M Y') }}</span></p>
            <p><span class="text-neutral-500">Supplier Invoice #:</span> <span class="font-semibold text-neutral-900">{{ $purchase->invoice_number ?: '—' }}</span></p>
            <p><span class="text-neutral-500">Stock Synced:</span> <span class="font-semibold text-neutral-900">{{ $purchase->stock_synced ? 'Yes' : 'No' }}</span></p>
            @if($purchase->creator)
                <p><span class="text-neutral-500">Recorded By:</span> <span class="font-semibold text-neutral-900">{{ $purchase->creator->name }}</span></p>
            @endif
        </div>

        <div class="bg-white border border-neutral-200 p-4 space-y-1.5 text-xs">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-400">Payment Summary</p>
            <p><span class="text-neutral-500">Method:</span> <span class="font-semibold text-neutral-900">{{ $purchase->is_split_payment ? 'Split Payment' : $purchase->payment_method }}</span></p>
            <p><span class="text-neutral-500">Status:</span> <span class="font-bold uppercase text-neutral-900">{{ $purchase->payment_status }}</span></p>
            <p><span class="text-neutral-500">Total Amount:</span> <span class="font-bold text-neutral-900">₹{{ number_format((float) $purchase->total_amount, 2) }}</span></p>
            <p><span class="text-neutral-500">Total Paid:</span> <span class="font-bold text-emerald-700">₹{{ number_format((float) $purchase->total_paid, 2) }}</span></p>
            <p><span class="text-neutral-500">Balance Due:</span> <span class="font-bold {{ (float) $purchase->balance_due > 0 ? 'text-rose-700' : 'text-neutral-900' }}">₹{{ number_format((float) $purchase->balance_due, 2) }}</span></p>
        </div>
    </div>

    <!-- Purchased Items -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="px-4 py-3 border-b border-neutral-200 bg-neutral-50">
            <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Purchased Items</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-neutral-200 bg-neutral-50 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                        <th class="px-4 py-3">Item</th>
                        <th class="px-4 py-3">SKU / Barcode</th>
                        <th class="px-4 py-3 text-right">Qty</th>
                        <th class="px-4 py-3 text-right">Unit Cost</th>
                        <th class="px-4 py-3 text-right">Line Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100">
                    @foreach($purchase->items as $item)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-neutral-900">{{ $item->product_name }}</td>
                            <td class="px-4 py-3 text-neutral-500">
                                {{ $item->sku ?: ($item->product?->barcodeValue() ?? '—') }}
                            </td>
                            <td class="px-4 py-3 text-right text-neutral-800">{{ $item->quantity }}</td>
                            <td class="px-4 py-3 text-right text-neutral-800">₹{{ number_format((float) $item->unit_cost, 2) }}</td>
                            <td class="px-4 py-3 text-right font-bold text-neutral-900">₹{{ number_format((float) $item->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-neutral-200 bg-neutral-50 text-xs">
                    <tr>
                        <td colspan="4" class="px-4 py-2 text-right text-neutral-600">Subtotal</td>
                        <td class="px-4 py-2 text-right font-semibold text-neutral-900">₹{{ number_format((float) $purchase->subtotal, 2) }}</td>
                    </tr>
                    <tr>
                        <td colspan="4" class="px-4 py-2 text-right text-neutral-600">Discount</td>
                        <td class="px-4 py-2 text-right font-semibold text-emerald-700">-₹{{ number_format((float) $purchase->discount_amount, 2) }}</td>
                    </tr>
                    <tr>
                        <td colspan="4" class="px-4 py-2 text-right text-neutral-600">Taxable Amount</td>
                        <td class="px-4 py-2 text-right font-semibold text-neutral-900">₹{{ number_format((float) $purchase->taxable_amount, 2) }}</td>
                    </tr>
                    <tr>
                        <td colspan="4" class="px-4 py-2 text-right text-neutral-600">Tax / GST</td>
                        <td class="px-4 py-2 text-right font-semibold text-neutral-900">₹{{ number_format((float) $purchase->tax_amount, 2) }}</td>
                    </tr>
                    <tr>
                        <td colspan="4" class="px-4 py-3 text-right font-bold text-neutral-900">Total Amount</td>
                        <td class="px-4 py-3 text-right font-bold text-neutral-900">₹{{ number_format((float) $purchase->total_amount, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Payment History & Additional Payment Form -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="{{ (float) $purchase->balance_due > 0 && auth()->user()->canEditContent() ? 'lg:col-span-7' : 'lg:col-span-12' }} bg-white border border-neutral-200 overflow-hidden">
            <div class="px-4 py-3 border-b border-neutral-200 bg-neutral-50">
                <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Payment History</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-neutral-200 bg-neutral-50 text-[10px] font-bold uppercase tracking-wider text-neutral-500">
                            <th class="px-4 py-2.5">Date</th>
                            <th class="px-4 py-2.5">Method</th>
                            <th class="px-4 py-2.5">Reference</th>
                            <th class="px-4 py-2.5 text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-neutral-100">
                        @forelse($purchase->payments as $payment)
                            <tr>
                                <td class="px-4 py-2.5 text-neutral-600">{{ $payment->paid_at?->format('d M Y') }}</td>
                                <td class="px-4 py-2.5 font-semibold text-neutral-900">{{ $payment->payment_method }}</td>
                                <td class="px-4 py-2.5 text-neutral-500">{{ $payment->payment_reference ?: '—' }}</td>
                                <td class="px-4 py-2.5 text-right font-bold text-emerald-700">₹{{ number_format((float) $payment->amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-6 text-center text-neutral-500">No payments recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if((float) $purchase->balance_due > 0 && auth()->user()->canEditContent())
            <div class="lg:col-span-5 bg-white border border-neutral-200 p-4 space-y-3">
                <div>
                    <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Record Additional Payment</h2>
                    <p class="text-[11px] text-neutral-500 mt-0.5">Remaining Balance Due: <strong class="text-rose-700">₹{{ number_format((float) $purchase->balance_due, 2) }}</strong></p>
                </div>

                <form action="{{ route('admin.purchases.payments.store', $purchase) }}" method="POST" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Method *</label>
                            <select name="payment_method" class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                <option value="Cash">Cash</option>
                                <option value="UPI">UPI</option>
                                <option value="Card">Card</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Amount (₹) *</label>
                            <input type="number" step="0.01" min="0.01" max="{{ (float) $purchase->balance_due }}"
                                   name="amount" value="{{ number_format((float) $purchase->balance_due, 2, '.', '') }}" required
                                   class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Paid Date *</label>
                            <input type="date" name="paid_at" value="{{ now()->toDateString() }}" required
                                   class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Reference (Optional)</label>
                            <input type="text" name="payment_reference" placeholder="UTR / Ref #"
                                   class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                        </div>
                    </div>

                    <button type="submit" class="w-full py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                        Record Payment
                    </button>
                </form>
            </div>
        @endif
    </div>

    @if($purchase->notes)
        <div class="bg-white border border-neutral-200 p-4 text-xs text-neutral-700">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-400 mb-1">Notes</p>
            <p>{{ $purchase->notes }}</p>
        </div>
    @endif

    @if(auth()->user()->isAdmin())
        <div class="flex justify-end">
            <form action="{{ route('admin.purchases.destroy', $purchase) }}" method="POST" onsubmit="return confirm('Delete this purchase record?');">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-3.5 py-2 border border-rose-300 text-rose-700 hover:bg-rose-50 text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Delete Record
                </button>
            </form>
        </div>
    @endif
</div>
@endsection
