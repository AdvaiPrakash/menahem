@extends('layouts.app')

@section('title', 'Verify Email · Menahem Luxury Home Essentials')

@section('content')
<div class="min-h-screen bg-[#FBFBF9] pt-28 pb-16 flex items-center justify-center px-4">
    <div class="max-w-md w-full bg-white rounded-3xl border border-neutral-200 shadow-sm overflow-hidden p-6 sm:p-10">
        <div class="text-center mb-6">
            <div class="w-12 h-12 rounded-2xl bg-[#384230]/10 text-[#384230] flex items-center justify-center mx-auto mb-3">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
            </div>
            <h1 class="text-2xl font-serif font-bold text-[#2B3326]">Verify Your Email</h1>
            <p class="text-xs text-[#5C6654] mt-1.5 leading-relaxed">
                Enter the 6-digit verification code sent to <strong class="text-[#2B3326]">{{ $email }}</strong>.
                <br>Code expires in {{ $expiresInMinutes }} minutes.
            </p>
        </div>

        @if(session('success'))
            <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-medium">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ route('customer.register.verify.submit') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="otp" class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5 text-center">
                    6-Digit Verification Code
                </label>
                <input id="otp"
                       type="text"
                       name="otp"
                       value="{{ old('otp') }}"
                       maxlength="6"
                       inputmode="numeric"
                       autocomplete="one-time-code"
                       required
                       autofocus
                       placeholder="••••••"
                       class="w-full px-4 py-3 rounded-xl border border-neutral-300 text-center text-2xl font-mono font-bold tracking-[0.5em] text-[#2B3326] focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
            </div>

            <button type="submit"
                    class="w-full py-3 rounded-xl bg-[#384230] hover:bg-[#2C3424] text-white text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer shadow-xs">
                Verify &amp; Create Account
            </button>
        </form>

        <div class="mt-6 pt-4 border-t border-neutral-100 text-center text-xs space-y-3"
             x-data="{ cooldown: {{ (int) $cooldownRemaining }} }"
             x-init="if (cooldown > 0) { const t = setInterval(() => { if (cooldown > 0) { cooldown--; } else { clearInterval(t); } }, 1000); }">
            <form action="{{ route('customer.register.resend') }}" method="POST">
                @csrf
                <button type="submit"
                        :disabled="cooldown > 0"
                        class="text-[#74826B] font-bold hover:underline disabled:opacity-50 disabled:no-underline cursor-pointer">
                    <span x-show="cooldown === 0">Resend Verification Code</span>
                    <span x-show="cooldown > 0" x-cloak x-text="`Resend code in ${cooldown}s`"></span>
                </button>
            </form>

            <p class="text-[#5C6654]">
                Wrong email?
                <a href="{{ route('customer.register') }}" class="text-[#2B3326] font-semibold hover:underline">Go back to Sign Up</a>
            </p>
        </div>
    </div>
</div>
@endsection
