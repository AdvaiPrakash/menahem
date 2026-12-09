@extends('admin.layouts.app')

@section('title', 'Razorpay Gateway Charges & Expenses')
@section('header_title', 'Razorpay Payment Gateway Charges')

@section('header_actions')
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.accounts.razorpay-charges.export-excel', request()->query()) }}"
           class="px-3.5 py-2 border border-emerald-700 bg-emerald-50 text-emerald-900 hover:bg-emerald-700 hover:text-white text-xs font-bold uppercase tracking-wider transition-colors">
            Download Excel (.xlsx)
        </a>
        <a href="{{ route('admin.accounts.razorpay-charges.export-pdf', request()->query()) }}"
           class="px-3.5 py-2 border border-rose-700 bg-rose-50 text-rose-900 hover:bg-rose-700 hover:text-white text-xs font-bold uppercase tracking-wider transition-colors">
            Download PDF (.pdf)
        </a>
        <a href="{{ route('admin.accounts.index') }}"
           class="px-3.5 py-2 border border-neutral-300 bg-white hover:bg-neutral-100 text-neutral-800 text-xs font-bold uppercase tracking-wider">
            &larr; Accounts Ledger
        </a>
    </div>
@endsection

@section('content')
<div class="space-y-6" x-data="{ reconcileOpen: false, txId: null, orderNum: '', orderAmount: 0, fee: 0, tax: 0, adj: 0, settlementId: '', paymentId: '', notes: '' }">

    <!-- KPI Summary -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Customer Payments</p>
            <p class="text-xl font-black text-neutral-900 mt-1">₹{{ number_format($summary['total_customer_payments'], 2) }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Gateway Deductions</p>
            <p class="text-xl font-black text-rose-700 mt-1">₹{{ number_format($summary['total_gateway_deductions'], 2) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Category: Razorpay Payment Gateway Charges</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Net Settlement</p>
            <p class="text-xl font-black text-emerald-700 mt-1">₹{{ number_format($summary['total_net_settlement'], 2) }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Reconciled</p>
            <p class="text-xl font-black text-neutral-900 mt-1">{{ $summary['reconciled_count'] }}</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Pending Reconciliation</p>
            <p class="text-xl font-black text-amber-700 mt-1">{{ $summary['pending_count'] }}</p>
        </div>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('admin.accounts.razorpay-charges') }}" class="bg-white border border-neutral-200 p-4 grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
        <div>
            <label class="block text-[10px] font-bold uppercase text-neutral-500 mb-1">Search</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Order #, Payment ID, Settlement ID"
                   class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-neutral-500 mb-1">From Date</label>
            <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}" class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-neutral-500 mb-1">To Date</label>
            <input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}" class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase text-neutral-500 mb-1">Status</label>
            <select name="reconciliation_status" class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                <option value="">All</option>
                <option value="pending" {{ ($filters['reconciliation_status'] ?? '') === 'pending' ? 'selected' : '' }}>Pending</option>
                <option value="reconciled" {{ ($filters['reconciliation_status'] ?? '') === 'reconciled' ? 'selected' : '' }}>Reconciled</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 px-4 py-2 bg-neutral-900 text-white text-xs font-bold uppercase tracking-wider cursor-pointer">Filter</button>
            <a href="{{ route('admin.accounts.razorpay-charges') }}" class="px-3 py-2 border border-neutral-300 text-xs font-semibold">Reset</a>
        </div>
    </form>

    <!-- Transactions Table -->
    <div class="bg-white border border-neutral-200 overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                <tr>
                    <th class="px-4 py-3">Payment Date</th>
                    <th class="px-4 py-3">Order ID</th>
                    <th class="px-4 py-3">Razorpay Payment ID</th>
                    <th class="px-4 py-3 text-right">Order Amount</th>
                    <th class="px-4 py-3 text-right">Gateway Fee</th>
                    <th class="px-4 py-3 text-right">Tax on Fee</th>
                    <th class="px-4 py-3 text-right">Total Deduction</th>
                    <th class="px-4 py-3 text-right">Net Settlement</th>
                    <th class="px-4 py-3">Settlement Ref</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-neutral-200">
                @forelse($transactions as $tx)
                    <tr class="hover:bg-neutral-50">
                        <td class="px-4 py-3">{{ $tx->payment_date?->format('d M Y, h:i A') }}</td>
                        <td class="px-4 py-3 font-mono font-bold">
                            @if($tx->order)
                                <a href="{{ route('admin.orders.show', $tx->order) }}" class="underline">#{{ $tx->order->order_number }}</a>
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-neutral-700">{{ $tx->razorpay_payment_id ?? '—' }}</td>
                        <td class="px-4 py-3 text-right font-semibold">₹{{ number_format($tx->order_amount, 2) }}</td>
                        <td class="px-4 py-3 text-right">₹{{ number_format($tx->gateway_fee, 2) }}</td>
                        <td class="px-4 py-3 text-right">₹{{ number_format($tx->gateway_tax, 2) }}</td>
                        <td class="px-4 py-3 text-right font-bold text-rose-700">₹{{ number_format($tx->total_deduction, 2) }}</td>
                        <td class="px-4 py-3 text-right font-bold text-emerald-700">₹{{ number_format($tx->net_settlement_amount, 2) }}</td>
                        <td class="px-4 py-3 font-mono">{{ $tx->settlement_id ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase border {{ $tx->reconciliation_status === 'reconciled' ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-amber-50 text-amber-800 border-amber-300' }}">
                                {{ strtoupper($tx->reconciliation_status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <button type="button"
                                    @click="txId = {{ $tx->id }}; orderNum = @js($tx->order?->order_number ?? ''); orderAmount = {{ $tx->order_amount }}; fee = {{ $tx->gateway_fee }}; tax = {{ $tx->gateway_tax }}; adj = {{ $tx->settlement_adjustment }}; settlementId = @js($tx->settlement_id ?? ''); paymentId = @js($tx->razorpay_payment_id ?? ''); notes = @js($tx->notes ?? ''); reconcileOpen = true"
                                    class="px-2.5 py-1 bg-neutral-900 text-white text-[10px] font-bold uppercase tracking-wider cursor-pointer">
                                Reconcile
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="11" class="px-4 py-8 text-center text-neutral-400">No Razorpay transactions recorded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4 border-t border-neutral-200">{{ $transactions->links() }}</div>
    </div>

    <!-- Reconcile Modal -->
    <div x-show="reconcileOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="bg-white border border-neutral-300 w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-200 pb-3">
                <h4 class="text-xs font-bold uppercase tracking-wider text-neutral-900">
                    Reconcile Razorpay Expense: #<span x-text="orderNum"></span>
                </h4>
                <button type="button" @click="reconcileOpen = false" class="font-bold cursor-pointer">&times;</button>
            </div>
            <form :action="'{{ url('/admin/accounts/razorpay-charges') }}/' + txId + '/reconcile'" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Actual Gateway Fee (₹) *</label>
                        <input type="number" name="gateway_fee" step="0.01" min="0" x-model="fee" required class="w-full px-3 py-2 border border-neutral-300 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">GST / Tax on Fee (₹)</label>
                        <input type="number" name="gateway_tax" step="0.01" min="0" x-model="tax" class="w-full px-3 py-2 border border-neutral-300 text-xs">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Adjustment (₹)</label>
                        <input type="number" name="settlement_adjustment" step="0.01" x-model="adj" class="w-full px-3 py-2 border border-neutral-300 text-xs">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Settlement ID</label>
                        <input type="text" name="settlement_id" x-model="settlementId" class="w-full px-3 py-2 border border-neutral-300 text-xs">
                    </div>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Razorpay Payment ID</label>
                    <input type="text" name="razorpay_payment_id" x-model="paymentId" class="w-full px-3 py-2 border border-neutral-300 text-xs">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Notes</label>
                    <textarea name="notes" rows="2" x-model="notes" class="w-full px-3 py-2 border border-neutral-300 text-xs"></textarea>
                </div>
                <div class="p-2.5 bg-neutral-50 border border-neutral-200 text-xs flex justify-between">
                    <span>Net Settlement:</span>
                    <strong x-text="'₹' + (Number(orderAmount) - Number(fee || 0) - Number(tax || 0) - Number(adj || 0)).toFixed(2)"></strong>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="reconcileOpen = false" class="px-4 py-2 border border-neutral-300 text-xs font-semibold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-neutral-900 text-white text-xs font-bold uppercase tracking-wider cursor-pointer">Save Reconciliation</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
