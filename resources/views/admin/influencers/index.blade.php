@extends('admin.layouts.app')

@section('title', 'Influencer & Offer Code Tracking')
@section('header_title', 'Influencer & Offer Code Tracking')

@section('header_actions')
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.coupons.index') }}"
           class="px-3.5 py-2 border border-neutral-300 bg-white hover:bg-neutral-100 text-neutral-800 text-xs font-bold uppercase tracking-wider">
            &larr; Offer Codes
        </a>
        <a href="{{ route('admin.influencers.export-csv', request()->query()) }}"
           class="px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider">
            Export CSV
        </a>
    </div>
@endsection

@section('content')
<div class="space-y-6" x-data="{ activeTab: 'overview', payModalOpen: false, payInfluencerId: null, payInfluencerName: '', payPending: 0 }">

    <!-- Filter Bar -->
    <form method="GET" action="{{ route('admin.influencers.index') }}" class="bg-white border border-neutral-200 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
        <div>
            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Search</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Influencer, code, phone, order..."
                   class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Influencer</label>
            <select name="influencer_id" class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                <option value="">All Influencers</option>
                @foreach($allInfluencers as $inf)
                    <option value="{{ $inf->id }}" {{ (string) ($filters['influencer_id'] ?? '') === (string) $inf->id ? 'selected' : '' }}>
                        {{ $inf->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Offer Code</label>
            <select name="coupon_id" class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                <option value="">All Offer Codes</option>
                @foreach($allCoupons as $c)
                    <option value="{{ $c->id }}" {{ (string) ($filters['coupon_id'] ?? '') === (string) $c->id ? 'selected' : '' }}>
                        {{ $c->code }}
                    </option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">From Date</label>
            <input type="date" name="from_date" value="{{ $filters['from_date'] ?? '' }}"
                   class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
        </div>
        <div>
            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">To Date</label>
            <input type="date" name="to_date" value="{{ $filters['to_date'] ?? '' }}"
                   class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 px-4 py-2 bg-neutral-900 text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                Filter
            </button>
            <a href="{{ route('admin.influencers.index') }}" class="px-3 py-2 border border-neutral-300 text-xs font-semibold text-neutral-700">
                Reset
            </a>
        </div>
    </form>

    <!-- Add Influencer Association -->
    <div class="bg-white border border-neutral-200 p-5">
        <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-900 pb-3 mb-4 border-b border-neutral-200">
            Assign Influencer to Offer Code
        </h3>
        <form action="{{ route('admin.influencers.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            @csrf
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Influencer Name *</label>
                <input type="text" name="name" required placeholder="e.g. Riya Kapoor"
                       class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Contact Info</label>
                <input type="text" name="contact_info" placeholder="Phone / Email / Handle"
                       class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Offer Code *</label>
                <select name="coupon_id" required class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                    <option value="">-- Select Code --</option>
                    @foreach($availableCoupons as $c)
                        <option value="{{ $c->id }}">{{ $c->code }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Commission Type *</label>
                <select name="commission_type" required class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                    <option value="percentage">Percentage (%)</option>
                    <option value="fixed">Fixed Amount (₹)</option>
                </select>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Rate / Amount *</label>
                <input type="number" name="commission_rate" step="0.01" min="0" required placeholder="10"
                       class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
            </div>
            <div>
                <input type="hidden" name="is_active" value="1">
                <button type="submit" class="w-full px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    + Add Influencer
                </button>
            </div>
        </form>
    </div>

    <!-- Section Tabs -->
    <div class="flex flex-wrap gap-2 border-b border-neutral-200 pb-2">
        <button type="button" @click="activeTab = 'overview'"
                :class="activeTab === 'overview' ? 'bg-neutral-900 text-white' : 'bg-white text-neutral-700 border border-neutral-300'"
                class="px-4 py-2 text-xs font-bold uppercase tracking-wider cursor-pointer">
            Offer Code &amp; Influencer Commission Summary
        </button>
        <button type="button" @click="activeTab = 'usage'"
                :class="activeTab === 'usage' ? 'bg-neutral-900 text-white' : 'bg-white text-neutral-700 border border-neutral-300'"
                class="px-4 py-2 text-xs font-bold uppercase tracking-wider cursor-pointer">
            Customer Usage History
        </button>
        <button type="button" @click="activeTab = 'payments'"
                :class="activeTab === 'payments' ? 'bg-neutral-900 text-white' : 'bg-white text-neutral-700 border border-neutral-300'"
                class="px-4 py-2 text-xs font-bold uppercase tracking-wider cursor-pointer">
            Commission Payment History
        </button>
    </div>

    <!-- Tab 1: Offer Code Overview & Influencer Commission Summary -->
    <div x-show="activeTab === 'overview'" class="bg-white border border-neutral-200 overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                <tr>
                    <th class="px-4 py-3">Influencer</th>
                    <th class="px-4 py-3">Offer Code</th>
                    <th class="px-4 py-3">Commission Rule</th>
                    <th class="px-4 py-3 text-right">Unique Customers</th>
                    <th class="px-4 py-3 text-right">Total Usage</th>
                    <th class="px-4 py-3 text-right">Successful Orders</th>
                    <th class="px-4 py-3 text-right">Eligible Sales</th>
                    <th class="px-4 py-3 text-right">Discount Given</th>
                    <th class="px-4 py-3 text-right">Total Commission</th>
                    <th class="px-4 py-3 text-right">Paid</th>
                    <th class="px-4 py-3 text-right">Pending</th>
                    <th class="px-4 py-3 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-neutral-200">
                @forelse($influencers as $inf)
                    @php $s = $summaries[$inf->id] ?? []; @endphp
                    <tr class="hover:bg-neutral-50">
                        <td class="px-4 py-3">
                            <div class="font-bold text-neutral-900">{{ $inf->name }}</div>
                            @if($inf->contact_info)
                                <div class="text-[11px] text-neutral-500">{{ $inf->contact_info }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono font-bold text-neutral-900">{{ $inf->coupon?->code ?? '—' }}</td>
                        <td class="px-4 py-3">
                            {{ $inf->commission_type === 'fixed' ? '₹'.number_format($inf->commission_rate, 2).' / order' : $inf->commission_rate.'%' }}
                        </td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $s['unique_customers'] ?? 0 }}</td>
                        <td class="px-4 py-3 text-right font-semibold">{{ $s['total_usage_count'] ?? 0 }}</td>
                        <td class="px-4 py-3 text-right font-semibold text-emerald-700">{{ $s['successful_orders'] ?? 0 }}</td>
                        <td class="px-4 py-3 text-right">₹{{ number_format($s['total_eligible_sales'] ?? 0, 2) }}</td>
                        <td class="px-4 py-3 text-right">₹{{ number_format($s['total_discount_given'] ?? 0, 2) }}</td>
                        <td class="px-4 py-3 text-right font-bold">₹{{ number_format($s['total_commission'] ?? 0, 2) }}</td>
                        <td class="px-4 py-3 text-right text-emerald-700 font-semibold">₹{{ number_format($s['paid_commission'] ?? 0, 2) }}</td>
                        <td class="px-4 py-3 text-right text-amber-700 font-bold">₹{{ number_format($s['pending_commission'] ?? 0, 2) }}</td>
                        <td class="px-4 py-3 text-right">
                            <button type="button"
                                    @click="payInfluencerId = {{ $inf->id }}; payInfluencerName = @js($inf->name); payPending = {{ $s['pending_commission'] ?? 0 }}; payModalOpen = true"
                                    class="px-2.5 py-1 bg-neutral-900 text-white text-[10px] font-bold uppercase tracking-wider cursor-pointer">
                                Record Payment
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="12" class="px-4 py-8 text-center text-neutral-400">
                            No influencers configured yet. Assign an influencer to an offer code above.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Tab 2: Customer Usage History -->
    <div x-show="activeTab === 'usage'" x-cloak class="bg-white border border-neutral-200 overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                <tr>
                    <th class="px-4 py-3">Customer Name</th>
                    <th class="px-4 py-3">Phone</th>
                    <th class="px-4 py-3">Order ID</th>
                    <th class="px-4 py-3">Order Date</th>
                    <th class="px-4 py-3">Offer Code</th>
                    <th class="px-4 py-3 text-right">Order Amount</th>
                    <th class="px-4 py-3 text-right">Discount</th>
                    <th class="px-4 py-3">Order Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-neutral-200">
                @forelse($usageHistory as $order)
                    <tr class="hover:bg-neutral-50">
                        <td class="px-4 py-3 font-semibold text-neutral-900">{{ $order->customer_name }}</td>
                        <td class="px-4 py-3 font-mono">{{ $order->customer_phone }}</td>
                        <td class="px-4 py-3 font-mono">
                            <a href="{{ route('admin.orders.show', $order) }}" class="underline font-bold">#{{ $order->order_number }}</a>
                        </td>
                        <td class="px-4 py-3">{{ $order->created_at?->format('d M Y, h:i A') }}</td>
                        <td class="px-4 py-3 font-mono font-bold">{{ $order->coupon_code }}</td>
                        <td class="px-4 py-3 text-right font-semibold">₹{{ number_format((float) $order->grand_total, 2) }}</td>
                        <td class="px-4 py-3 text-right text-emerald-700">-₹{{ number_format((float) $order->discount_amount, 2) }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase border border-neutral-300 bg-neutral-50">
                                {{ strtoupper($order->order_status) }} ({{ strtoupper($order->payment_status) }})
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-neutral-400">No offer code usage found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4 border-t border-neutral-200">{{ $usageHistory->links() }}</div>
    </div>

    <!-- Tab 3: Commission Payment History -->
    <div x-show="activeTab === 'payments'" x-cloak class="bg-white border border-neutral-200 overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                <tr>
                    <th class="px-4 py-3">Payment Date</th>
                    <th class="px-4 py-3">Influencer</th>
                    <th class="px-4 py-3 text-right">Amount</th>
                    <th class="px-4 py-3">Method</th>
                    <th class="px-4 py-3">Transaction Ref</th>
                    <th class="px-4 py-3">Notes</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-neutral-200">
                @forelse($paymentHistory as $pay)
                    <tr>
                        <td class="px-4 py-3">{{ $pay->payment_date?->format('d M Y') }}</td>
                        <td class="px-4 py-3 font-bold">{{ $pay->influencer?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-right font-bold text-emerald-700">₹{{ number_format((float) $pay->amount, 2) }}</td>
                        <td class="px-4 py-3">{{ $pay->payment_method }}</td>
                        <td class="px-4 py-3 font-mono">{{ $pay->transaction_reference ?? '—' }}</td>
                        <td class="px-4 py-3 text-neutral-600">{{ $pay->notes ?? '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-neutral-400">No commission payments recorded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4 border-t border-neutral-200">{{ $paymentHistory->links() }}</div>
    </div>

    <!-- Record Commission Payment Modal -->
    <div x-show="payModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="bg-white border border-neutral-300 w-full max-w-md p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-200 pb-3">
                <h4 class="text-xs font-bold uppercase tracking-wider text-neutral-900">
                    Record Commission Payment: <span x-text="payInfluencerName"></span>
                </h4>
                <button type="button" @click="payModalOpen = false" class="text-neutral-500 hover:text-neutral-900 font-bold cursor-pointer">&times;</button>
            </div>
            <form :action="'{{ url('/admin/influencers') }}/' + payInfluencerId + '/payments'" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">
                        Payment Amount (₹) * <span class="text-neutral-400">(Pending: ₹<span x-text="Number(payPending).toFixed(2)"></span>)</span>
                    </label>
                    <input type="number" name="amount" step="0.01" min="0.01" :value="payPending > 0 ? payPending : ''" required
                           class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Payment Date *</label>
                        <input type="date" name="payment_date" value="{{ date('Y-m-d') }}" required
                               class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Method *</label>
                        <select name="payment_method" required class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                            <option value="Bank Transfer">Bank Transfer</option>
                            <option value="UPI">UPI</option>
                            <option value="Cash">Cash</option>
                            <option value="Cheque">Cheque</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Transaction Reference</label>
                    <input type="text" name="transaction_reference" placeholder="UTR / Ref ID (optional)"
                           class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase text-neutral-600 mb-1">Notes</label>
                    <textarea name="notes" rows="2" class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="payModalOpen = false" class="px-4 py-2 border border-neutral-300 text-xs font-semibold cursor-pointer">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-neutral-900 text-white text-xs font-bold uppercase tracking-wider cursor-pointer">Save Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
