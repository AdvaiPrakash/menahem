@extends('layouts.app')

@section('title', "Order #{$order->order_number} · Menahem")

@section('content')
<div class="min-h-screen bg-[#FBFBF9] pt-28 pb-16">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="mb-6 flex items-center justify-between gap-3 flex-wrap">
            <a href="{{ route('account.orders') }}" class="text-xs font-bold text-[#74826B] hover:underline flex items-center gap-1">
                &larr; Back to all orders
            </a>
            <div class="flex items-center gap-2 flex-wrap">
                @if(! $order->isCancelled() && in_array($order->order_status, ['placed', 'confirmed', 'processing'], true))
                    <form method="POST" action="{{ route('account.orders.cancel', ['orderNumber' => $order->order_number]) }}"
                          onsubmit="return confirm('Are you sure you want to cancel order #{{ $order->order_number }}?');">
                        @csrf
                        <button type="submit"
                                class="inline-flex items-center px-4 py-2 rounded-lg border border-rose-300 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold transition-colors cursor-pointer">
                            Cancel Order
                        </button>
                    </form>
                @endif
                @if(! $order->isPaid() && ! $order->isCancelled() && in_array($order->payment_status, ['pending', 'failed'], true))
                    <button type="button"
                            onclick="window.retryOrderPayment('{{ $order->order_number }}', this)"
                            class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#384230] text-white text-xs font-bold hover:bg-[#2C3424] transition-colors cursor-pointer">
                        <span>{{ $order->payment_status === 'failed' ? 'Retry Payment' : 'Pay Now' }}</span>
                    </button>
                @endif
                @if($order->invoice || $order->isPaid())
                    <a href="{{ route('account.orders.invoice', ['orderNumber' => $order->order_number]) }}" 
                       class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-[#384230] text-white text-xs font-bold hover:bg-[#2C3424] transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        <span>Download Tax Invoice (PDF)</span>
                    </a>
                @endif
            </div>
        </div>

        @if(session('success'))
            <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                {{ session('success') }}
            </div>
        @endif
        @if(session('error'))
            <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
                {{ session('error') }}
            </div>
        @endif

        @include('account.partials.pay-now-script')

        <div class="bg-white rounded-2xl border border-neutral-200 shadow-sm p-6 sm:p-10 space-y-6">
            <div class="flex flex-col sm:flex-row justify-between items-start gap-4 pb-6 border-b border-neutral-200">
                <div>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $order->isPaid() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                        {{ ucfirst($order->payment_status) }}
                    </span>
                    <h1 class="text-2xl font-serif font-bold text-[#2B3326] mt-2">Order #{{ $order->order_number }}</h1>
                    <p class="text-xs text-[#5C6654] mt-1">Placed on {{ $order->created_at->format('d M Y, h:i A') }}</p>
                </div>
                <div class="text-left sm:text-right">
                    <span class="text-xs text-slate-500 block">Total Amount</span>
                    <span class="text-2xl font-bold text-[#384230]">₹{{ number_format($order->grand_total, 2) }}</span>
                </div>
            </div>

            <!-- Items -->
            <div class="divide-y divide-neutral-100">
                @foreach($order->items as $item)
                    <div class="py-4 flex items-center justify-between gap-4 text-xs">
                        <div>
                            <h4 class="font-bold text-sm text-[#2B3326]">{{ $item->product_name }}</h4>
                            @if($item->custom_size)
                                <p class="text-[#74826B] font-medium mt-0.5">Custom Size: {{ $item->custom_size }}</p>
                            @endif
                            <p class="text-[#5C6654] mt-0.5">Quantity: {{ $item->quantity }} × ₹{{ number_format($item->unit_price, 2) }}</p>
                        </div>
                        <span class="font-bold text-sm text-[#2B3326]">₹{{ number_format($item->total_amount, 2) }}</span>
                    </div>
                @endforeach
            </div>

            <!-- Summary Breakdown -->
            <div class="pt-6 border-t border-neutral-200 space-y-2 text-xs">
                <div class="flex justify-between text-[#5C6654]">
                    <span>Subtotal:</span>
                    <span class="font-bold text-[#2B3326]">₹{{ number_format($order->subtotal, 2) }}</span>
                </div>
                @if($order->discount_amount > 0)
                    <div class="flex justify-between text-emerald-700 font-bold">
                        <span>Coupon Discount ({{ $order->coupon_code }}):</span>
                        <span>-₹{{ number_format($order->discount_amount, 2) }}</span>
                    </div>
                @endif
                <div class="flex justify-between text-[#5C6654]">
                    <span>Total GST:</span>
                    <span>₹{{ number_format($order->total_tax, 2) }}</span>
                </div>
                <div class="flex justify-between text-[#5C6654]">
                    <span>Shipping:</span>
                    <span>{{ $order->shipping_fee == 0 ? 'FREE' : '₹'.number_format($order->shipping_fee, 2) }}</span>
                </div>
                <div class="pt-3 border-t border-neutral-200 flex justify-between text-base font-bold text-[#2B3326]">
                    <span>Grand Total:</span>
                    <span>₹{{ number_format($order->grand_total, 2) }}</span>
                </div>
            </div>

            <!-- Delivery Address, Payment & Order Timeline -->
            @php
                $shipping = is_array($order->shipping_address) ? $order->shipping_address : [];
                $steps = ['placed' => 'Placed', 'confirmed' => 'Confirmed', 'processing' => 'Processing', 'shipped' => 'Shipped', 'delivered' => 'Delivered'];
                $stepKeys = array_keys($steps);
                $currentIdx = array_search($order->order_status, $stepKeys, true);
            @endphp
            <div class="pt-6 border-t border-neutral-200 grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
                <div class="bg-neutral-50 rounded-xl p-4 border border-neutral-100 space-y-1">
                    <h3 class="font-bold text-[#2B3326] uppercase tracking-wider text-[11px] mb-2">Delivery Address</h3>
                    <p class="font-semibold text-[#2B3326]">{{ $order->customer_name }}</p>
                    <p class="text-[#5C6654]">{{ $shipping['address_line1'] ?? '' }} {{ $shipping['address_line2'] ?? '' }}</p>
                    <p class="text-[#5C6654]">{{ $shipping['city'] ?? '' }}, {{ $shipping['state'] ?? '' }} {{ $shipping['pin_code'] ?? '' }}</p>
                    <p class="text-[#5C6654]">{{ $shipping['country'] ?? 'India' }}</p>
                    @if($order->customer_phone)
                        <p class="text-[#5C6654] pt-1">Phone: {{ $order->customer_phone }}</p>
                    @endif
                </div>
                <div class="bg-neutral-50 rounded-xl p-4 border border-neutral-100 space-y-2">
                    <h3 class="font-bold text-[#2B3326] uppercase tracking-wider text-[11px]">Payment & Status</h3>
                    <p class="text-[#5C6654]">Payment Method: <strong class="text-[#2B3326]">{{ ucfirst($order->payment_method ?: 'Razorpay') }}</strong></p>
                    <p class="text-[#5C6654]">Payment Status: <strong class="text-[#2B3326]">{{ ucfirst($order->payment_status) }}</strong></p>
                    <p class="text-[#5C6654]">Order Status: <strong class="text-[#2B3326]">{{ ucfirst($order->order_status) }}</strong></p>
                    @if(! $order->isCancelled() && $currentIdx !== false)
                        <div class="pt-2 flex items-center gap-1.5 flex-wrap">
                            @foreach($steps as $key => $label)
                                @php $idx = array_search($key, $stepKeys, true); @endphp
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $idx <= $currentIdx ? 'bg-[#384230] text-white' : 'bg-neutral-200 text-neutral-500' }}">
                                    {{ $label }}
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
