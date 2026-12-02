@extends('admin.layouts.app')

@section('title', 'User Profile · ' . $customer->name)
@section('header_title', 'User Profile Details')

@section('header_actions')
    <a href="{{ route('admin.customers.index') }}"
       class="inline-flex items-center gap-2 px-3 py-2 border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-semibold uppercase tracking-wider transition-colors">
        &larr; Back to Users
    </a>
@endsection

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left Column: Profile Details & Security -->
    <div class="space-y-6">
        <!-- Customer Profile Summary -->
        <div class="bg-white border border-neutral-200 p-6 space-y-4">
            <div class="flex items-center gap-3 pb-4 border-b border-neutral-200">
                <div class="w-12 h-12 bg-neutral-900 text-white font-bold flex items-center justify-center text-base shrink-0">
                    {{ strtoupper(substr($customer->name, 0, 1)) }}
                </div>
                <div class="min-w-0">
                    <h2 class="text-base font-bold text-neutral-900 truncate">{{ $customer->name }}</h2>
                    <p class="text-xs font-mono text-neutral-500 truncate">{{ $customer->email }}</p>
                </div>
            </div>

            <dl class="space-y-3 text-xs">
                <div class="flex items-center justify-between gap-2">
                    <dt class="text-neutral-500 font-semibold uppercase tracking-wider">Account Status</dt>
                    <dd>
                        @if($customer->email_verified_at || $customer->google_id)
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-800 border border-emerald-200">
                                Active &amp; Verified
                            </span>
                        @else
                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-800 border border-amber-200">
                                Active
                            </span>
                        @endif
                    </dd>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <dt class="text-neutral-500 font-semibold uppercase tracking-wider">Auth Method</dt>
                    <dd class="font-semibold text-neutral-900">
                        {{ $customer->customer_type === 'google' ? 'Google OAuth' : 'Email & Password' }}
                    </dd>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <dt class="text-neutral-500 font-semibold uppercase tracking-wider">Phone</dt>
                    <dd class="font-semibold text-neutral-900">{{ $customer->phone ?: 'Not provided' }}</dd>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <dt class="text-neutral-500 font-semibold uppercase tracking-wider">Registered On</dt>
                    <dd class="font-semibold text-neutral-900">{{ $customer->created_at?->format('M d, Y h:i A') }}</dd>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <dt class="text-neutral-500 font-semibold uppercase tracking-wider">Email Verified</dt>
                    <dd class="font-semibold text-neutral-900">
                        {{ $customer->email_verified_at ? $customer->email_verified_at->format('M d, Y h:i A') : ($customer->google_id ? 'Verified via Google' : 'Not verified') }}
                    </dd>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <dt class="text-neutral-500 font-semibold uppercase tracking-wider">Last Sign In</dt>
                    <dd class="font-semibold text-neutral-900">{{ $customer->last_login_at ? $customer->last_login_at->format('M d, Y h:i A') : 'Never' }}</dd>
                </div>

                <div class="flex items-center justify-between gap-2">
                    <dt class="text-neutral-500 font-semibold uppercase tracking-wider">Total Orders</dt>
                    <dd class="font-bold text-neutral-900">{{ $customer->orders_count }}</dd>
                </div>
            </dl>

            @if($customer->customerLead)
                <div class="pt-3 border-t border-neutral-200 flex items-center justify-between text-xs">
                    <span class="text-neutral-500 font-semibold">CRM Lead Record</span>
                    <a href="{{ route('admin.leads.show', $customer->customerLead) }}" class="text-neutral-900 font-bold underline">
                        View Lead #{{ $customer->customerLead->id }}
                    </a>
                </div>
            @endif
        </div>

        <!-- Secure Password Reset / Change -->
        <div class="bg-white border border-neutral-200 p-6 space-y-4">
            <div class="border-b border-neutral-200 pb-3">
                <h3 class="text-sm font-bold text-neutral-900 uppercase tracking-wider">Reset / Change Password</h3>
                <p class="text-[11px] text-neutral-500 mt-1">
                    Existing passwords are never stored in plain text or displayed. Set a new password below to reset access securely.
                </p>
            </div>

            <form action="{{ route('admin.customers.password', $customer) }}" method="POST" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="password" class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">
                        New Password (Min. 8 characters) *
                    </label>
                    <input id="password"
                           type="password"
                           name="password"
                           required
                           minlength="8"
                           autocomplete="new-password"
                           placeholder="••••••••"
                           class="w-full px-3.5 py-2.5 border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                </div>

                <div>
                    <label for="password_confirmation" class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">
                        Confirm New Password *
                    </label>
                    <input id="password_confirmation"
                           type="password"
                           name="password_confirmation"
                           required
                           minlength="8"
                           autocomplete="new-password"
                           placeholder="••••••••"
                           class="w-full px-3.5 py-2.5 border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                </div>

                <button type="submit"
                        class="w-full py-2.5 px-4 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer">
                    Update Password
                </button>
            </form>
        </div>
    </div>

    <!-- Right Column: Customer Orders -->
    <div class="lg:col-span-2 bg-white border border-neutral-200 overflow-hidden">
        <div class="p-5 border-b border-neutral-200 flex items-center justify-between">
            <div>
                <h3 class="text-base font-bold text-neutral-900">Recent Orders</h3>
                <p class="text-xs text-neutral-500">Orders associated with this customer account</p>
            </div>
            <span class="text-xs font-semibold px-2.5 py-1 bg-neutral-100 text-neutral-700 border border-neutral-200">
                {{ $customer->orders_count }} Total
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-neutral-600">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[11px] uppercase font-bold tracking-wider text-neutral-500">
                    <tr>
                        <th class="px-5 py-3">Order #</th>
                        <th class="px-5 py-3">Date</th>
                        <th class="px-5 py-3">Payment</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($customer->orders as $order)
                    <tr class="hover:bg-neutral-50">
                        <td class="px-5 py-3.5 font-mono font-bold text-neutral-900">
                            <a href="{{ route('admin.orders.show', $order) }}" class="underline">
                                {{ $order->order_number }}
                            </a>
                        </td>
                        <td class="px-5 py-3.5">{{ $order->created_at?->format('M d, Y') }}</td>
                        <td class="px-5 py-3.5 uppercase font-semibold">{{ $order->payment_status }}</td>
                        <td class="px-5 py-3.5 uppercase font-semibold">{{ $order->order_status }}</td>
                        <td class="px-5 py-3.5 text-right font-bold text-neutral-900">₹{{ number_format((float) $order->grand_total, 2) }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-5 py-10 text-center text-neutral-500">
                            No orders placed by this customer yet.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
