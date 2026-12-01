@extends('layouts.app')

@section('title', 'Create Account · Menahem Luxury Home Essentials')

@section('content')
<div class="min-h-screen bg-[#FBFBF9] pt-28 pb-16 flex items-center justify-center px-4">
    <div class="max-w-md w-full bg-white rounded-3xl border border-neutral-200 shadow-sm overflow-hidden p-6 sm:p-10">
        <div class="text-center mb-6">
            <h1 class="text-2xl font-serif font-bold text-[#2B3326]">Create Account</h1>
            <p class="text-xs text-[#5C6654] mt-1">Track orders, manage addresses, and save favorites</p>
        </div>

        @if($errors->any())
            <div class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Google OAuth Button -->
        <a href="{{ route('auth.google', ['source' => 'login']) }}" 
           class="w-full flex items-center justify-center gap-3 py-3 px-4 rounded-xl border border-neutral-300 bg-white hover:bg-neutral-50 text-[#2B3326] text-xs font-bold shadow-2xs transition-all mb-4">
            <svg class="w-4 h-4" viewBox="0 0 24 24">
                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
            </svg>
            <span>Sign up with Google</span>
        </a>

        <div class="relative flex py-2 items-center mb-4">
            <div class="flex-grow border-t border-neutral-200"></div>
            <span class="flex-shrink mx-3 text-[11px] uppercase tracking-wider text-neutral-400 font-semibold">Or with email</span>
            <div class="flex-grow border-t border-neutral-200"></div>
        </div>

        <form action="{{ route('customer.register.submit') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Full Name</label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="Priya Sharma"
                       class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Email Address</label>
                <input type="email" name="email" value="{{ old('email') }}" required placeholder="priya@example.com"
                       class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Mobile Number</label>
                <input type="tel" name="phone" value="{{ old('phone') }}" placeholder="+91 98201 23456"
                       class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Password (Min. 8 characters)</label>
                <input type="password" name="password" required placeholder="••••••••"
                       class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
            </div>

            <div>
                <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Confirm Password</label>
                <input type="password" name="password_confirmation" required placeholder="••••••••"
                       class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
            </div>

            <button type="submit" 
                    class="w-full py-3 rounded-xl bg-[#384230] hover:bg-[#2C3424] text-white text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer shadow-xs">
                Create Account
            </button>
        </form>

        <div class="mt-6 pt-4 border-t border-neutral-100 text-center text-xs space-y-2">
            <p class="text-[#5C6654]">
                Already have an account? 
                <a href="{{ route('customer.login') }}" class="text-[#74826B] font-bold hover:underline">Sign in</a>
            </p>
        </div>
    </div>
</div>
@endsection
