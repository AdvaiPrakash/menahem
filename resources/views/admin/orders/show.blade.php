@extends('admin.layouts.app')

@section('title', "Order #{$order->order_number}")
@section('header_title', "Order Details: #{$order->order_number}")

@section('header_actions')
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.orders.address-label', $order) }}"
           class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-neutral-100 text-neutral-900 border border-neutral-300 text-xs font-semibold uppercase tracking-wider transition-all shadow-none">
            <span>Download Address</span>
        </a>
        <a href="{{ route('admin.orders.address-label.print', $order) }}"
           target="_blank"
           class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-neutral-100 text-neutral-900 border border-neutral-300 text-xs font-semibold uppercase tracking-wider transition-all shadow-none">
            <span>Print Address</span>
        </a>
        <a href="{{ route('admin.orders.invoice', $order) }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-semibold uppercase tracking-wider transition-all shadow-none">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
            <span>Download Invoice (PDF)</span>
        </a>
    </div>
@endsection

@section('content')
<div class="space-y-4">
    <!-- Top Header Card (Compact) -->
    <div class="bg-white p-4 sm:p-5 border border-neutral-200 shadow-none">
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 pb-4 border-b border-neutral-200">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-lg font-bold font-mono text-neutral-900">#{{ $order->order_number }}</h2>
                    <span class="px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider border
                        {{ $order->payment_status === 'paid' ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-amber-50 text-amber-800 border-amber-300' }}">
                        {{ ucfirst($order->payment_status) }}
                    </span>
                    <span class="px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider border
                        {{ $order->order_status === 'delivered' ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-neutral-100 text-neutral-800 border-neutral-300' }}">
                        {{ ucfirst($order->order_status) }}
                    </span>
                </div>
                <p class="text-[11px] text-neutral-500 mt-1">
                    Placed {{ $order->created_at->format('d M Y, h:i A') }} • Payment Ref: <span class="font-mono">{{ $order->razorpay_payment_id ?: 'Pending' }}</span>
                </p>
            </div>

            <div class="sm:text-right">
                <span class="text-[10px] text-neutral-400 block uppercase tracking-wider">Total Payable</span>
                <span class="text-xl font-bold text-neutral-900">₹{{ number_format($order->grand_total, 2) }}</span>
            </div>
        </div>

        <!-- Details Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-4 text-xs">
            <div>
                <h4 class="font-bold uppercase tracking-wider text-neutral-400 mb-1">Customer</h4>
                <p class="text-sm font-bold text-neutral-900">{{ $order->customer_name }}</p>
                <p class="text-neutral-600 mt-0.5">{{ $order->customer_phone ?: 'No phone provided' }}</p>
                <p class="text-neutral-600">{{ $order->customer_email }}</p>
                @if($order->customer_gstin)
                    <p class="mt-1 font-semibold text-neutral-900">GSTIN: {{ $order->customer_gstin }}</p>
                @endif
                <span class="inline-block mt-1.5 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-neutral-100 text-neutral-800 border border-neutral-300">
                    {{ ucfirst($order->customer_type) }} Customer
                </span>
            </div>

            <div>
                <h4 class="font-bold uppercase tracking-wider text-neutral-400 mb-1">Shipping Address</h4>
                @php $s = $order->shipping_address ?? []; @endphp
                <p class="text-sm font-bold text-neutral-900">{{ $s['full_name'] ?? $order->customer_name }}</p>
                <p class="text-neutral-600 mt-0.5">{{ $s['phone'] ?? $order->customer_phone }}</p>
                <p class="text-neutral-600 mt-0.5">
                    {{ $s['address_line1'] ?? '' }} {{ $s['address_line2'] ?? '' }}<br>
                    {{ $s['city'] ?? '' }}, {{ $s['state'] ?? '' }} - {{ $s['pin_code'] ?? '' }}
                </p>
            </div>

            <div>
                <h4 class="font-bold uppercase tracking-wider text-neutral-400 mb-1">Billing &amp; Payment</h4>
                @php $b = $order->billing_address ?? []; @endphp
                <p class="text-sm font-bold text-neutral-900">{{ $b['full_name'] ?? $order->customer_name }}</p>
                <p class="text-neutral-600 mt-0.5">
                    {{ $b['address_line1'] ?? '' }} {{ $b['address_line2'] ?? '' }}<br>
                    {{ $b['city'] ?? '' }}, {{ $b['state'] ?? '' }} - {{ $b['pin_code'] ?? '' }}
                </p>
                <div class="mt-2 pt-2 border-t border-neutral-200">
                    <p class="text-neutral-500">
                        Method: <strong class="text-neutral-800">{{ $order->payment_method ?: 'Razorpay' }}</strong>
                        @if($order->isSimulatedPayment())
                            <span class="ml-1.5 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wider bg-amber-100 text-amber-900 border border-amber-300">
                                Simulated Test
                            </span>
                        @endif
                    </p>
                    @if($order->paid_at)
                        <p class="text-neutral-500">Paid At: <strong class="text-neutral-800">{{ $order->paid_at->format('d M Y, h:i A') }}</strong></p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Status Management Card -->
    <div x-data="{
            savedOrderStatus: '{{ $order->order_status }}',
            savedPaymentStatus: '{{ $order->payment_status }}',
            orderStatus: '{{ $order->order_status }}',
            paymentStatus: '{{ $order->payment_status }}',
            trackingInfo: '',
            notes: @js((string) ($order->notes ?? '')),
            showConfirmModal: false,
            isUpdating: false,
            isSavingTracking: false,
            feedbackSuccess: '',
            feedbackError: '',
            onStatusSelectChange() {
                this.feedbackSuccess = '';
                this.feedbackError = '';
                if (this.orderStatus !== this.savedOrderStatus || this.paymentStatus !== this.savedPaymentStatus) {
                    this.showConfirmModal = true;
                }
            },
            cancelConfirm() {
                this.orderStatus = this.savedOrderStatus;
                this.paymentStatus = this.savedPaymentStatus;
                this.showConfirmModal = false;
            },
            async submitUpdate(mode = 'status') {
                if (this.isUpdating || this.isSavingTracking) return;
                this.feedbackSuccess = '';
                this.feedbackError = '';
                if (mode === 'tracking') {
                    if (!this.trackingInfo.trim()) {
                        this.feedbackError = 'Please enter tracking information before saving.';
                        return;
                    }
                    this.isSavingTracking = true;
                } else {
                    this.isUpdating = true;
                }

                const payload = {
                    order_status: this.orderStatus,
                    payment_status: this.paymentStatus
                };
                if (this.trackingInfo.trim() !== '') {
                    payload.tracking_info = this.trackingInfo.trim();
                }
                if (this.notes.trim() !== '') {
                    payload.notes = this.notes.trim();
                }

                try {
                    const res = await fetch('{{ route('admin.orders.status', $order) }}', {
                        method: 'PATCH',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();
                    if (!res.ok || !data.success) {
                        throw new Error(data.message || 'Failed to update order status.');
                    }
                    this.savedOrderStatus = data.order_status;
                    this.savedPaymentStatus = data.payment_status;
                    this.orderStatus = data.order_status;
                    this.paymentStatus = data.payment_status;
                    if (data.notes !== null && data.notes !== undefined) {
                        this.notes = data.notes;
                    }
                    if (mode === 'tracking') {
                        this.trackingInfo = '';
                    }
                    this.showConfirmModal = false;
                    this.feedbackSuccess = data.message || 'Order updated successfully.';
                } catch (err) {
                    this.feedbackError = err.message || 'Unable to update order. Please try again.';
                } finally {
                    this.isUpdating = false;
                    this.isSavingTracking = false;
                }
            }
         }"
         class="bg-white p-4 sm:p-5 border border-neutral-200 shadow-none">
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-neutral-200">
            <h3 class="text-sm font-bold uppercase tracking-wider text-neutral-700">
                Order Status &amp; Fulfillment
            </h3>
            <div class="flex items-center gap-2 text-[11px]">
                <span class="px-2 py-0.5 font-bold uppercase tracking-wider border bg-neutral-100 text-neutral-800 border-neutral-300" x-text="'Order: ' + savedOrderStatus"></span>
                <span class="px-2 py-0.5 font-bold uppercase tracking-wider border"
                      :class="savedPaymentStatus === 'paid' ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-amber-50 text-amber-800 border-amber-300'"
                      x-text="'Payment: ' + savedPaymentStatus"></span>
            </div>
        </div>

        <!-- Inline Feedback -->
        <div x-show="feedbackSuccess" x-cloak class="mt-3 p-3 bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs font-semibold flex items-center justify-between">
            <span x-text="feedbackSuccess"></span>
            <button type="button" @click="feedbackSuccess = ''" class="text-emerald-700 font-bold px-1 cursor-pointer">&times;</button>
        </div>
        <div x-show="feedbackError" x-cloak class="mt-3 p-3 bg-rose-50 border border-rose-300 text-rose-800 text-xs font-semibold flex items-center justify-between">
            <span x-text="feedbackError"></span>
            <button type="button" @click="feedbackError = ''" class="text-rose-700 font-bold px-1 cursor-pointer">&times;</button>
        </div>

        <form action="{{ route('admin.orders.status', $order) }}"
              method="POST"
              @submit.prevent="showConfirmModal = true"
              class="mt-4 space-y-4">
            @csrf
            @method('PATCH')

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">
                        Order / Fulfillment Status
                    </label>
                    <select name="order_status"
                            x-model="orderStatus"
                            @change="onStatusSelectChange()"
                            class="w-full px-3.5 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                        <option value="placed">Placed</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="processing">Processing</option>
                        <option value="shipped">Shipped</option>
                        <option value="delivered">Delivered</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">
                        Payment Status
                    </label>
                    <select name="payment_status"
                            x-model="paymentStatus"
                            @change="onStatusSelectChange()"
                            class="w-full px-3.5 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                        <option value="paid">Paid</option>
                        <option value="pending">Pending</option>
                        <option value="failed">Failed</option>
                        <option value="refunded">Refunded</option>
                    </select>
                </div>
            </div>

            <!-- Tracking Information with dedicated Save button -->
            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                <div class="sm:col-span-9">
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">
                        Tracking Information
                    </label>
                    <input type="text"
                           name="tracking_info"
                           x-model="trackingInfo"
                           placeholder="Courier partner & tracking ID (e.g. DTDC: D12345678)"
                           class="w-full px-3.5 py-2 text-xs rounded-none border border-neutral-300 focus:outline-none focus:border-neutral-900 bg-white">
                </div>
                <div class="sm:col-span-3">
                    <button type="button"
                            @click="submitUpdate('tracking')"
                            :disabled="isSavingTracking || isUpdating"
                            class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 border border-neutral-900 bg-white hover:bg-neutral-900 text-neutral-900 hover:text-white text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer disabled:opacity-50">
                        <svg x-show="isSavingTracking" x-cloak class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span x-text="isSavingTracking ? 'Saving...' : 'Save Tracking'">Save Tracking</span>
                    </button>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">
                    Internal Admin Notes (Optional)
                </label>
                <textarea name="notes" rows="2"
                          x-model="notes"
                          placeholder="Optional internal notes or customer update details..."
                          class="w-full px-3.5 py-2 text-xs rounded-none border border-neutral-300 focus:outline-none focus:border-neutral-900 bg-white"></textarea>
            </div>

            <div class="flex items-center justify-end">
                <button type="submit"
                        :disabled="isUpdating || isSavingTracking"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer disabled:opacity-50">
                    <svg x-show="isUpdating" x-cloak class="w-3.5 h-3.5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                    </svg>
                    <span x-text="isUpdating ? 'Updating...' : 'Update Order Status'">Update Order Status</span>
                </button>
            </div>
        </form>

        <!-- Confirmation Modal (Desktop & Mobile Tap Friendly) -->
        <div x-show="showConfirmModal"
             x-cloak
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
             role="dialog"
             aria-modal="true">
            <div class="w-full max-w-sm bg-white border border-neutral-300 p-5 shadow-xl space-y-4">
                <div class="border-b border-neutral-200 pb-2.5">
                    <h4 class="text-sm font-bold uppercase tracking-wider text-neutral-900">Confirm Status Update</h4>
                </div>
                <p class="text-xs text-neutral-700 leading-relaxed">
                    Are you sure you want to update?
                </p>
                <div class="p-2.5 bg-neutral-50 border border-neutral-200 text-[11px] space-y-1 text-neutral-700">
                    <div>Order Status: <strong class="uppercase text-neutral-900" x-text="orderStatus"></strong></div>
                    <div>Payment Status: <strong class="uppercase text-neutral-900" x-text="paymentStatus"></strong></div>
                </div>
                <div class="flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2 pt-1">
                    <button type="button"
                            @click="cancelConfirm()"
                            :disabled="isUpdating"
                            class="px-4 py-2 border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider cursor-pointer">
                        Cancel
                    </button>
                    <button type="button"
                            @click="submitUpdate('status')"
                            :disabled="isUpdating"
                            class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer disabled:opacity-50">
                        <svg x-show="isUpdating" x-cloak class="w-3.5 h-3.5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span x-text="isUpdating ? 'Updating...' : 'Confirm Update'">Confirm Update</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Ordered Items Table -->
    <div class="bg-white border border-neutral-200 shadow-none overflow-hidden">
        <div class="p-4 border-b border-neutral-200 flex items-center justify-between">
            <h3 class="text-sm font-bold uppercase tracking-wider text-neutral-700">
                Ordered Products ({{ $order->items->count() }})
            </h3>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-50 text-neutral-700 uppercase font-semibold border-b border-neutral-200">
                    <tr>
                        <th class="py-3 px-4">Item Details</th>
                        <th class="py-3 px-3">HSN</th>
                        <th class="py-3 px-3 text-center">Qty</th>
                        <th class="py-3 px-3 text-right">Unit Price</th>
                        <th class="py-3 px-3 text-right">Taxable</th>
                        <th class="py-3 px-3 text-center">GST %</th>
                        <th class="py-3 px-4 text-right">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @foreach($order->items as $item)
                        <tr>
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-3">
                                    @if($item->product && $item->product->image)
                                        <img src="{{ $item->product->image }}" alt="{{ $item->product_name }}" class="w-10 h-10 object-cover bg-neutral-100 border border-neutral-200 shrink-0">
                                    @endif
                                    <div>
                                        <span class="font-bold text-neutral-900 text-sm block">{{ $item->product_name }}</span>
                                        @if($item->custom_size)
                                            <span class="text-[11px] text-neutral-500">Size: {{ $item->custom_size }}</span>
                                        @endif
                                        @if($item->sku)
                                            <span class="text-[10px] text-neutral-400 font-mono block">SKU: {{ $item->sku }}</span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-3 font-mono text-neutral-600">{{ $item->hsn_code }}</td>
                            <td class="py-3 px-3 text-center font-bold text-neutral-900">{{ $item->quantity }}</td>
                            <td class="py-3 px-3 text-right">₹{{ number_format($item->unit_price, 2) }}</td>
                            <td class="py-3 px-3 text-right font-medium">₹{{ number_format($item->taxable_value, 2) }}</td>
                            <td class="py-3 px-3 text-center font-semibold text-neutral-700">{{ (float)$item->gst_rate }}%</td>
                            <td class="py-3 px-4 text-right font-bold text-neutral-900">₹{{ number_format($item->total_amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <!-- Totals Summary Breakdown -->
        <div class="p-6 bg-neutral-50 border-t border-neutral-200 flex flex-col sm:flex-row justify-between gap-6 text-xs">
            <div class="max-w-md text-neutral-500">
                @if($order->coupon_code)
                    <div class="p-2.5 bg-neutral-100 border border-neutral-300 font-mono text-xs text-neutral-900 mb-2">
                        Applied Coupon: <strong>{{ $order->coupon_code }}</strong> (Discount: ₹{{ number_format($order->discount_amount, 2) }})
                    </div>
                @endif
                <p>Tax invoice compliant with Central Goods and Services Tax Act. Associated with permanent customer lead record.</p>
            </div>

            <div class="w-full sm:w-80 space-y-1.5">
                <div class="flex justify-between text-neutral-600">
                    <span>Subtotal:</span>
                    <span class="font-semibold text-neutral-900">₹{{ number_format($order->subtotal, 2) }}</span>
                </div>
                @if($order->discount_amount > 0)
                    <div class="flex justify-between text-neutral-900 font-medium">
                        <span>Coupon Discount:</span>
                        <span>-₹{{ number_format($order->discount_amount, 2) }}</span>
                    </div>
                @endif
                <div class="flex justify-between text-neutral-600">
                    <span>Taxable Amount:</span>
                    <span class="font-semibold text-neutral-900">₹{{ number_format($order->taxable_amount, 2) }}</span>
                </div>
                @if($order->cgst_amount > 0)
                    <div class="flex justify-between text-neutral-600">
                        <span>CGST:</span>
                        <span>₹{{ number_format($order->cgst_amount, 2) }}</span>
                    </div>
                    <div class="flex justify-between text-neutral-600">
                        <span>SGST:</span>
                        <span>₹{{ number_format($order->sgst_amount, 2) }}</span>
                    </div>
                @endif
                @if($order->igst_amount > 0)
                    <div class="flex justify-between text-neutral-600">
                        <span>IGST (Integrated Tax):</span>
                        <span>₹{{ number_format($order->igst_amount, 2) }}</span>
                    </div>
                @endif
                <div class="flex justify-between text-neutral-600">
                    <span>Shipping Charges:</span>
                    <span>{{ $order->shipping_fee == 0 ? 'FREE' : '₹'.number_format($order->shipping_fee, 2) }}</span>
                </div>
                @if($order->gateway_fee > 0)
                    <div class="flex justify-between text-neutral-600">
                        <span>Gateway Charges:</span>
                        <span>₹{{ number_format($order->gateway_fee, 2) }}</span>
                    </div>
                @endif
                <div class="pt-2 border-t border-neutral-300 flex justify-between text-base font-bold text-neutral-900">
                    <span>Grand Total:</span>
                    <span>₹{{ number_format($order->grand_total, 2) }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Email Delivery History for this Order & Invoice -->
    @if(isset($emailLogs) && $emailLogs->isNotEmpty())
    <div class="bg-white border border-neutral-200 p-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pb-4 border-b border-neutral-200">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wider text-neutral-900">Email Delivery History</h2>
                <p class="text-xs text-neutral-500 mt-0.5">SMTP acceptance status for order alerts, tax invoice, and status notifications.</p>
            </div>
            <a href="{{ route('admin.email-logs.index') }}" class="text-xs font-bold uppercase tracking-wider text-neutral-900 underline">
                Open Email Delivery Dashboard &rarr;
            </a>
        </div>

        <div class="divide-y divide-neutral-200 mt-2">
            @foreach($emailLogs as $log)
                <div class="py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                    <div class="space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-neutral-900">{{ $log->subject }}</span>
                            @if($log->isAccepted())
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-800 border border-emerald-200">SMTP Accepted</span>
                            @elseif($log->isPending() || $log->isSending())
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-800 border border-amber-200">{{ $log->statusLabel() }}</span>
                            @elseif($log->isUncertain())
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-orange-50 text-orange-800 border border-orange-300">Uncertain</span>
                            @else
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-red-50 text-red-800 border border-red-200">Failed</span>
                            @endif
                        </div>
                        <p class="text-[11px] text-neutral-500">
                            To: <span class="font-mono">{{ $log->recipient_email }}</span>
                            @if($log->sent_at)
                                &middot; Accepted: {{ $log->sent_at->format('d M Y, h:i A') }}
                            @elseif($log->scheduled_for)
                                &middot; Scheduled: {{ $log->scheduled_for->format('d M Y, h:i A') }}
                            @endif
                        </p>
                        @if($log->error_message)
                            <p class="text-[11px] text-red-700">{{ $log->error_message }}</p>
                        @endif
                    </div>

                    <div class="shrink-0">
                        @if($log->isFailed())
                            <form method="POST" action="{{ route('admin.email-logs.retry', $log) }}">
                                @csrf
                                <button type="submit" class="px-3 py-1.5 bg-neutral-900 hover:bg-black text-white text-[11px] font-bold uppercase tracking-wider cursor-pointer">
                                    Retry Email
                                </button>
                            </form>
                        @elseif($log->isUncertain())
                            <a href="{{ route('admin.email-logs.index', ['status' => 'uncertain']) }}" class="inline-block px-3 py-1.5 bg-orange-600 text-white text-[11px] font-bold uppercase tracking-wider">
                                Review & Resend
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
