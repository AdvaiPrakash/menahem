@extends('admin.layouts.app')

@section('title', 'Registered Users')
@section('header_title', 'Registered Users')

@section('content')
<div class="space-y-4">
    <!-- Filter & Search Bar -->
    <div class="bg-white border border-neutral-200 p-4">
        <form method="GET" action="{{ route('admin.customers.index') }}" class="flex flex-col sm:flex-row gap-3">
            <input type="text"
                   name="q"
                   value="{{ $search }}"
                   placeholder="Search by name, email, or phone..."
                   class="flex-1 px-3.5 py-2 border border-neutral-300 text-xs focus:outline-none focus:border-neutral-900">
            <select name="type" class="px-3.5 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
                <option value="">All Registration Types</option>
                <option value="registered" {{ $type === 'registered' ? 'selected' : '' }}>Email / Password</option>
                <option value="google" {{ $type === 'google' ? 'selected' : '' }}>Google OAuth</option>
            </select>
            <button type="submit" class="px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                Filter
            </button>
            @if($search !== '' || $type !== '')
                <a href="{{ route('admin.customers.index') }}" class="px-4 py-2 border border-neutral-300 text-neutral-700 hover:bg-neutral-50 text-xs font-semibold text-center">
                    Reset
                </a>
            @endif
        </form>
    </div>

    <!-- Users Table / Cards -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="p-5 border-b border-neutral-200 flex items-center justify-between">
            <div>
                <h2 class="text-base font-bold text-neutral-900">Customer Accounts</h2>
                <p class="text-xs text-neutral-500">View registered customer profiles, verification status, and manage account security</p>
            </div>
            <span class="text-xs font-semibold px-2.5 py-1 bg-neutral-100 text-neutral-700 border border-neutral-200">
                {{ $customers->total() }} Registered
            </span>
        </div>

        <!-- Desktop Table -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-sm text-neutral-600">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[11px] uppercase font-bold tracking-wider text-neutral-500">
                    <tr>
                        <th class="px-5 py-3.5">User</th>
                        <th class="px-5 py-3.5">Email Address</th>
                        <th class="px-5 py-3.5">Registration</th>
                        <th class="px-5 py-3.5">Account Status</th>
                        <th class="px-5 py-3.5">Orders</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($customers as $customer)
                    <tr class="hover:bg-neutral-50 transition-colors">
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-3">
                                <div class="w-8 h-8 bg-neutral-100 text-neutral-800 font-bold flex items-center justify-center text-xs border border-neutral-300 shrink-0">
                                    {{ strtoupper(substr($customer->name, 0, 1)) }}
                                </div>
                                <div class="min-w-0">
                                    <p class="font-bold text-neutral-900 truncate max-w-[180px]">{{ $customer->name }}</p>
                                    @if($customer->phone)
                                        <p class="text-[11px] text-neutral-500">{{ $customer->phone }}</p>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-4 font-mono text-xs text-neutral-700">
                            {{ $customer->email }}
                        </td>
                        <td class="px-5 py-4 text-xs">
                            <span class="inline-block px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider border {{ $customer->customer_type === 'google' ? 'bg-blue-50 text-blue-800 border-blue-200' : 'bg-neutral-100 text-neutral-800 border-neutral-200' }}">
                                {{ $customer->customer_type === 'google' ? 'Google' : 'Email Signup' }}
                            </span>
                            <p class="text-[11px] text-neutral-500 mt-1">{{ $customer->created_at?->format('M d, Y') }}</p>
                        </td>
                        <td class="px-5 py-4">
                            @if($customer->email_verified_at || $customer->google_id)
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-800 border border-emerald-200">
                                    Active &amp; Verified
                                </span>
                            @else
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-800 border border-amber-200">
                                    Active
                                </span>
                            @endif
                        </td>
                        <td class="px-5 py-4 text-xs font-bold text-neutral-900">
                            {{ $customer->orders_count }}
                        </td>
                        <td class="px-5 py-4 text-right">
                            <a href="{{ route('admin.customers.show', $customer) }}"
                               class="px-3 py-1.5 bg-neutral-900 hover:bg-black text-white text-xs font-semibold transition-colors">
                                View Profile
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-10 text-center text-xs text-neutral-500">
                            No registered customer accounts found.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Mobile Cards -->
        <div class="block md:hidden divide-y divide-neutral-200">
            @forelse($customers as $customer)
            <div class="p-4 space-y-2.5">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="font-bold text-neutral-900 text-sm truncate">{{ $customer->name }}</h3>
                        <p class="text-xs font-mono text-neutral-500 truncate">{{ $customer->email }}</p>
                    </div>
                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-800 border border-emerald-200 shrink-0">
                        {{ $customer->email_verified_at || $customer->google_id ? 'Verified' : 'Active' }}
                    </span>
                </div>
                <div class="flex items-center justify-between text-xs text-neutral-500">
                    <span>{{ $customer->customer_type === 'google' ? 'Google' : 'Email Signup' }} · {{ $customer->created_at?->format('M d, Y') }}</span>
                    <span class="font-bold text-neutral-800">{{ $customer->orders_count }} orders</span>
                </div>
                <div class="pt-2 border-t border-neutral-100 flex justify-end">
                    <a href="{{ route('admin.customers.show', $customer) }}"
                       class="px-3 py-1.5 bg-neutral-900 text-white text-xs font-semibold">
                        View Profile
                    </a>
                </div>
            </div>
            @empty
            <div class="p-6 text-center text-xs text-neutral-500">
                No registered customer accounts found.
            </div>
            @endforelse
        </div>

        @if($customers->hasPages())
            <div class="p-4 border-t border-neutral-200">
                {{ $customers->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
