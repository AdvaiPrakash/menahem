@extends('admin.layouts.app')

@section('title', 'Email Delivery & Quota')
@section('page_title', 'Email Delivery & Hostinger Quota')

@section('content')
<div class="space-y-6" x-data="{
    uncertainModalOpen: false,
    uncertainRetryUrl: '',
    uncertainSubject: '',
    uncertainRecipient: '',
    uncertainConfirmed: false,
    openUncertainModal(url, subject, recipient) {
        this.uncertainRetryUrl = url;
        this.uncertainSubject = subject;
        this.uncertainRecipient = recipient;
        this.uncertainConfirmed = false;
        this.uncertainModalOpen = true;
    }
}">

    <!-- Hostinger 24-Hour Quota Overview -->
    <div class="bg-white border border-neutral-200 p-5">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-neutral-200 pb-4">
            <div>
                <h2 class="text-sm font-bold uppercase tracking-wider text-neutral-900">Hostinger 24-Hour Outgoing Quota</h2>
                <p class="text-xs text-neutral-500 mt-1">
                    Sender: <span class="font-mono font-semibold text-neutral-800">{{ config('mail.enquiry_from.address', 'info@menahem.co.in') }}</span>
                    &middot; Note: <strong>SMTP Accepted</strong> means Hostinger SMTP accepted the message; actual inbox delivery depends on the recipient mail server.
                </p>
            </div>
            <div class="text-left lg:text-right">
                <span class="text-xs font-bold uppercase tracking-wider text-neutral-500">Rolling 24h Total</span>
                <p class="text-xl font-bold text-neutral-900 font-mono">
                    {{ $quota['total_used'] }} / {{ $quota['hard_ceiling'] }}
                    <span class="text-xs font-normal text-neutral-500">(of {{ $quota['daily_limit'] }} daily limit)</span>
                </p>
            </div>
        </div>

        @if($quota['is_cooldown_active'])
            <div class="mt-4 p-3 bg-amber-50 border border-amber-300 text-amber-900 text-xs flex items-start gap-2.5">
                <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                <div>
                    <p class="font-bold uppercase tracking-wider">Hostinger SMTP Daily Limit Cooldown Active</p>
                    <p class="mt-0.5">Hostinger SMTP reported a quota/rate limit (including any manual Webmail sends). Queued emails are safely paused until <span class="font-mono font-semibold">{{ \Carbon\Carbon::parse($quota['cooldown_until'])->format('d M Y, h:i A') }}</span> and will resume automatically.</p>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mt-4">
            <div class="p-3.5 bg-neutral-50 border border-neutral-200">
                <p class="text-[11px] font-bold uppercase tracking-wider text-neutral-500">Transactional Used (24h)</p>
                <p class="text-lg font-bold text-neutral-900 mt-1 font-mono">{{ $quota['transactional_used'] }} / {{ $quota['transactional_cap'] }}</p>
                <p class="text-[11px] text-neutral-500 mt-0.5">Remaining: <strong class="text-neutral-800">{{ $quota['transactional_remaining'] }}</strong></p>
            </div>

            <div class="p-3.5 bg-neutral-50 border border-neutral-200">
                <p class="text-[11px] font-bold uppercase tracking-wider text-neutral-500">OTP Reserve Used (24h)</p>
                <p class="text-lg font-bold text-neutral-900 mt-1 font-mono">{{ $quota['otp_used'] }} / {{ $quota['otp_reserve'] }} <span class="text-xs font-normal text-neutral-500">reserved</span></p>
                <p class="text-[11px] text-neutral-500 mt-0.5">OTP Remaining (to ceiling): <strong class="text-neutral-800">{{ $quota['otp_remaining'] }}</strong></p>
            </div>

            <div class="p-3.5 bg-neutral-50 border border-neutral-200">
                <p class="text-[11px] font-bold uppercase tracking-wider text-neutral-500">Webmail Buffer</p>
                <p class="text-lg font-bold text-neutral-900 mt-1 font-mono">{{ $quota['webmail_buffer'] }} emails</p>
                <p class="text-[11px] text-neutral-500 mt-0.5">Reserved for manual Webmail sends</p>
            </div>

            <div class="p-3.5 bg-neutral-50 border border-neutral-200">
                <p class="text-[11px] font-bold uppercase tracking-wider text-neutral-500">Queue Health</p>
                <p class="text-sm font-bold text-neutral-900 mt-1">
                    Pending: <span class="font-mono text-amber-700">{{ $counts['pending'] }}</span>
                    &middot; Failed: <span class="font-mono text-red-700">{{ $counts['failed'] }}</span>
                    &middot; Uncertain: <span class="font-mono text-orange-700">{{ $counts['uncertain'] }}</span>
                </p>
                <p class="text-[11px] text-neutral-500 mt-1">SMTP Accepted (all time): <strong class="font-mono text-emerald-700">{{ $counts['accepted'] }}</strong></p>
            </div>
        </div>
    </div>

    <!-- Status Quick Tabs -->
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.email-logs.index') }}"
           class="px-3.5 py-2 text-xs font-bold uppercase tracking-wider border {{ $filters['status'] === '' ? 'bg-neutral-900 text-white border-neutral-900' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-50' }}">
            All ({{ $counts['all'] }})
        </a>
        <a href="{{ route('admin.email-logs.index', array_merge(request()->except('page'), ['status' => 'pending'])) }}"
           class="px-3.5 py-2 text-xs font-bold uppercase tracking-wider border {{ $filters['status'] === 'pending' ? 'bg-amber-600 text-white border-amber-600' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-50' }}">
            Pending ({{ $counts['pending'] }})
        </a>
        <a href="{{ route('admin.email-logs.index', array_merge(request()->except('page'), ['status' => 'accepted'])) }}"
           class="px-3.5 py-2 text-xs font-bold uppercase tracking-wider border {{ $filters['status'] === 'accepted' ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-50' }}">
            SMTP Accepted ({{ $counts['accepted'] }})
        </a>
        <a href="{{ route('admin.email-logs.index', array_merge(request()->except('page'), ['status' => 'failed'])) }}"
           class="px-3.5 py-2 text-xs font-bold uppercase tracking-wider border {{ $filters['status'] === 'failed' ? 'bg-red-700 text-white border-red-700' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-50' }}">
            Failed ({{ $counts['failed'] }})
        </a>
        <a href="{{ route('admin.email-logs.index', array_merge(request()->except('page'), ['status' => 'uncertain'])) }}"
           class="px-3.5 py-2 text-xs font-bold uppercase tracking-wider border {{ $filters['status'] === 'uncertain' ? 'bg-orange-700 text-white border-orange-700' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-50' }}">
            Uncertain ({{ $counts['uncertain'] }})
        </a>
    </div>

    <!-- Filters -->
    <form method="GET" action="{{ route('admin.email-logs.index') }}" class="bg-white border border-neutral-200 p-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
                    <option value="">All Statuses</option>
                    <option value="pending" @selected($filters['status'] === 'pending')>Pending</option>
                    <option value="sending" @selected($filters['status'] === 'sending')>Sending</option>
                    <option value="accepted" @selected($filters['status'] === 'accepted')>SMTP Accepted</option>
                    <option value="failed" @selected($filters['status'] === 'failed')>Failed</option>
                    <option value="uncertain" @selected($filters['status'] === 'uncertain')>Uncertain</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Email Type</label>
                <select name="email_type" class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
                    <option value="">All Types</option>
                    @foreach($emailTypes as $typeKey => $typeLabel)
                        <option value="{{ $typeKey }}" @selected($filters['email_type'] === $typeKey)>{{ $typeLabel }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-600 mb-1">From Date</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}"
                       class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-600 mb-1">To Date</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}"
                       class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Search</label>
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Recipient or subject..."
                       class="w-full px-3 py-2 border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Filter
                </button>
                <a href="{{ route('admin.email-logs.index') }}" class="px-3 py-2 border border-neutral-300 bg-white hover:bg-neutral-50 text-xs font-semibold text-neutral-700">
                    Reset
                </a>
            </div>
        </div>
    </form>

    <!-- Desktop Table -->
    <div class="hidden md:block bg-white border border-neutral-200 overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="border-b border-neutral-200 bg-neutral-50 text-[11px] font-bold uppercase tracking-wider text-neutral-600">
                    <th class="px-4 py-3">Type & Subject</th>
                    <th class="px-4 py-3">Recipient</th>
                    <th class="px-4 py-3">Related Record</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Timestamps & Attempts</th>
                    <th class="px-4 py-3">Error / Message ID</th>
                    <th class="px-4 py-3 text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-neutral-200 text-xs">
                @forelse($logs as $log)
                    <tr class="hover:bg-neutral-50/70 align-top">
                        <td class="px-4 py-3 max-w-xs">
                            <span class="inline-block px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-neutral-100 text-neutral-800 border border-neutral-200 mb-1">
                                {{ $emailTypes[$log->email_type] ?? $log->email_type }}
                            </span>
                            <p class="font-semibold text-neutral-900 break-words">{{ $log->subject }}</p>
                        </td>

                        <td class="px-4 py-3">
                            <p class="font-mono text-neutral-900">{{ $log->recipient_email }}</p>
                            @if($log->recipient_name)
                                <p class="text-[11px] text-neutral-500">{{ $log->recipient_name }}</p>
                            @endif
                        </td>

                        <td class="px-4 py-3">
                            @if($log->emailable instanceof \App\Models\Order)
                                <a href="{{ route('admin.orders.show', $log->emailable) }}" class="font-mono font-semibold text-neutral-900 underline hover:text-black">
                                    Order #{{ $log->emailable->order_number }}
                                </a>
                            @elseif($log->emailable instanceof \App\Models\Invoice)
                                <div class="space-y-0.5">
                                    <p class="font-mono font-semibold text-neutral-900">{{ $log->emailable->invoice_number }}</p>
                                    @if($log->emailable->order_id)
                                        <a href="{{ route('admin.orders.show', $log->emailable->order_id) }}" class="text-[11px] text-neutral-600 underline hover:text-black">
                                            View Order
                                        </a>
                                    @endif
                                </div>
                            @elseif($log->emailable instanceof \App\Models\Inquiry)
                                <a href="{{ route('admin.inquiries.show', $log->emailable) }}" class="font-semibold text-neutral-900 underline hover:text-black">
                                    Inquiry #{{ $log->emailable->id }}
                                </a>
                            @else
                                <span class="text-neutral-400">&mdash;</span>
                            @endif
                        </td>

                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($log->isAccepted())
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider bg-emerald-50 text-emerald-800 border border-emerald-200">
                                    SMTP Accepted
                                </span>
                            @elseif($log->isPending() || $log->isSending())
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider bg-amber-50 text-amber-800 border border-amber-200">
                                    {{ $log->statusLabel() }}
                                </span>
                            @elseif($log->isUncertain())
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider bg-orange-50 text-orange-800 border border-orange-300">
                                    Uncertain
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 text-[11px] font-bold uppercase tracking-wider bg-red-50 text-red-800 border border-red-200">
                                    Failed
                                </span>
                            @endif
                        </td>

                        <td class="px-4 py-3 text-[11px] text-neutral-600 space-y-0.5 whitespace-nowrap">
                            <p>Created: <span class="font-mono">{{ $log->created_at?->format('d M Y, H:i') }}</span></p>
                            @if($log->sent_at)
                                <p class="text-emerald-700">Accepted: <span class="font-mono">{{ $log->sent_at->format('d M Y, H:i') }}</span></p>
                            @elseif($log->scheduled_for)
                                <p class="text-amber-700">Scheduled: <span class="font-mono">{{ $log->scheduled_for->format('d M Y, H:i') }}</span></p>
                            @endif
                            <p>Attempts: <span class="font-mono font-semibold">{{ $log->attempts }}</span></p>
                        </td>

                        <td class="px-4 py-3 max-w-xs">
                            @if($log->error_message)
                                <p class="text-[11px] text-red-700 break-words">{{ $log->error_message }}</p>
                            @elseif($log->smtp_message_id)
                                <p class="text-[11px] font-mono text-neutral-500 break-all">{{ $log->smtp_message_id }}</p>
                            @else
                                <span class="text-neutral-400">&mdash;</span>
                            @endif
                        </td>

                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if($log->isFailed())
                                <form method="POST" action="{{ route('admin.email-logs.retry', $log) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="px-3 py-1.5 bg-neutral-900 hover:bg-black text-white text-[11px] font-bold uppercase tracking-wider cursor-pointer">
                                        Retry Email
                                    </button>
                                </form>
                            @elseif($log->isUncertain())
                                <button type="button"
                                        @click="openUncertainModal('{{ route('admin.email-logs.retry', $log) }}', @js($log->subject), @js($log->recipient_email))"
                                        class="px-3 py-1.5 bg-orange-600 hover:bg-orange-700 text-white text-[11px] font-bold uppercase tracking-wider cursor-pointer">
                                    Review & Resend
                                </button>
                            @else
                                <span class="text-[11px] text-neutral-400 font-medium">Locked</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-xs text-neutral-500">
                            No email delivery records match your filters.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <!-- Mobile Cards -->
    <div class="md:hidden space-y-3">
        @forelse($logs as $log)
            <div class="bg-white border border-neutral-200 p-4 space-y-2.5 text-xs">
                <div class="flex items-start justify-between gap-2">
                    <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-neutral-100 text-neutral-800 border border-neutral-200">
                        {{ $emailTypes[$log->email_type] ?? $log->email_type }}
                    </span>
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

                <p class="font-semibold text-neutral-900">{{ $log->subject }}</p>
                <p class="font-mono text-neutral-700">{{ $log->recipient_email }}</p>

                <div class="text-[11px] text-neutral-500 flex flex-wrap gap-x-4 gap-y-1">
                    <span>Created: {{ $log->created_at?->format('d M, H:i') }}</span>
                    <span>Attempts: {{ $log->attempts }}</span>
                    @if($log->sent_at)
                        <span class="text-emerald-700">Accepted: {{ $log->sent_at->format('d M, H:i') }}</span>
                    @endif
                </div>

                @if($log->error_message)
                    <p class="p-2 bg-red-50 border border-red-200 text-[11px] text-red-700 break-words">{{ $log->error_message }}</p>
                @endif

                <div class="pt-2 border-t border-neutral-100 flex items-center justify-between">
                    <div>
                        @if($log->emailable instanceof \App\Models\Order)
                            <a href="{{ route('admin.orders.show', $log->emailable) }}" class="font-mono font-semibold underline">Order #{{ $log->emailable->order_number }}</a>
                        @elseif($log->emailable instanceof \App\Models\Invoice && $log->emailable->order_id)
                            <a href="{{ route('admin.orders.show', $log->emailable->order_id) }}" class="font-mono font-semibold underline">{{ $log->emailable->invoice_number }}</a>
                        @endif
                    </div>

                    @if($log->isFailed())
                        <form method="POST" action="{{ route('admin.email-logs.retry', $log) }}">
                            @csrf
                            <button type="submit" class="px-3 py-1.5 bg-neutral-900 text-white text-[11px] font-bold uppercase tracking-wider">Retry Email</button>
                        </form>
                    @elseif($log->isUncertain())
                        <button type="button"
                                @click="openUncertainModal('{{ route('admin.email-logs.retry', $log) }}', @js($log->subject), @js($log->recipient_email))"
                                class="px-3 py-1.5 bg-orange-600 text-white text-[11px] font-bold uppercase tracking-wider">
                            Review & Resend
                        </button>
                    @endif
                </div>
            </div>
        @empty
            <div class="bg-white border border-neutral-200 p-6 text-center text-xs text-neutral-500">
                No email delivery records match your filters.
            </div>
        @endforelse
    </div>

    <!-- Pagination -->
    @if($logs->hasPages())
        <div>{{ $logs->links() }}</div>
    @endif

    <!-- Uncertain Email Explicit Confirmation Modal -->
    <div x-show="uncertainModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
        <div class="bg-white border border-neutral-300 max-w-md w-full p-6 space-y-4" @click.away="uncertainModalOpen = false">
            <h3 class="text-sm font-bold uppercase tracking-wider text-orange-800">Confirm Resend of Uncertain Email</h3>
            <p class="text-xs text-neutral-700 leading-relaxed">
                The previous SMTP attempt for <strong x-text="uncertainSubject"></strong> to <span class="font-mono" x-text="uncertainRecipient"></span> was interrupted before confirmation was recorded.
                Hostinger may have already accepted and delivered it.
            </p>
            <p class="text-xs text-neutral-600 bg-orange-50 border border-orange-200 p-3">
                Please check the <strong>Sent</strong> folder in Hostinger Webmail (<span class="font-mono">{{ config('mail.enquiry_from.address', 'info@menahem.co.in') }}</span>) before resending to avoid sending a duplicate email.
            </p>

            <form method="POST" :action="uncertainRetryUrl" class="space-y-4">
                @csrf
                <input type="hidden" name="confirm_uncertain" value="1">

                <label class="flex items-start gap-2 text-xs text-neutral-800 cursor-pointer">
                    <input type="checkbox" x-model="uncertainConfirmed" required class="mt-0.5">
                    <span>I have checked the Sent folder and confirm I want to resend this email.</span>
                </label>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="uncertainModalOpen = false" class="px-4 py-2 border border-neutral-300 text-xs font-semibold text-neutral-700 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" :disabled="!uncertainConfirmed"
                            class="px-4 py-2 bg-orange-600 hover:bg-orange-700 disabled:opacity-50 text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                        Confirm & Resend
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
