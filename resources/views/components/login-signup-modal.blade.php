@php
    $hasAuthErrors = Auth::guard('web')->guest() && $errors->any();
    $initialAuthTab = old('auth_flow') === 'register' ? 'register' : (old('auth_flow') === 'login' ? 'login' : 'options');
    $serverGuestMode = Auth::guard('web')->guest() && (bool) session('guest_mode', false);
    $suppressAutoOpen = request()->routeIs('customer.login*', 'customer.register*');
@endphp
<div x-data="{
    modalOpen: {{ $hasAuthErrors && ! $suppressAutoOpen ? 'true' : 'false' }},
    authTab: '{{ $initialAuthTab }}',
    init() {
        @auth('web')
            try {
                sessionStorage.removeItem('menahem_guest_mode');
                sessionStorage.removeItem('menahem_entry_dismissed');
                sessionStorage.removeItem('menahem_cart_guest');
                localStorage.removeItem('menahem_guest_acknowledged');
                localStorage.removeItem('menahem_cart_guest');
                localStorage.removeItem('menahem_cart');
            } catch (e) {}
            return;
        @endauth

        @guest('web')
            let activeGuest = false;
            let dismissed = false;
            const serverGuestMode = {{ $serverGuestMode ? 'true' : 'false' }};
            const hasAuthErrors = {{ $hasAuthErrors ? 'true' : 'false' }};
            const suppressAutoOpen = {{ $suppressAutoOpen ? 'true' : 'false' }};

            try {
                localStorage.removeItem('menahem_guest_acknowledged');
                localStorage.removeItem('menahem_cart_guest');
                localStorage.removeItem('menahem_cart');
                activeGuest = sessionStorage.getItem('menahem_guest_mode') === 'true';
                dismissed = sessionStorage.getItem('menahem_entry_dismissed') === 'true';
            } catch (e) {}

            if (!activeGuest && serverGuestMode) {
                fetch('{{ route('guest.end') }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    }
                }).catch(() => {});
            }

            if (!suppressAutoOpen && !hasAuthErrors && !activeGuest && !dismissed) {
                setTimeout(() => {
                    this.modalOpen = true;
                }, 800);
            }
        @endguest
    },
    dismissModal() {
        try {
            sessionStorage.setItem('menahem_entry_dismissed', 'true');
        } catch (e) {}
        this.modalOpen = false;
    },
    continueAsGuest() {
        try {
            sessionStorage.setItem('menahem_guest_mode', 'true');
            sessionStorage.removeItem('menahem_entry_dismissed');
            localStorage.removeItem('menahem_guest_acknowledged');
        } catch (e) {}

        fetch('{{ route('guest.start') }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json'
            }
        }).catch(() => {});

        this.modalOpen = false;
        window.dispatchEvent(new CustomEvent('guest-mode-started'));
    },
    openModal(tab = 'options') {
        this.authTab = tab;
        this.modalOpen = true;
    }
}"
@open-auth-modal.window="openModal($event.detail?.tab || 'options')"
x-cloak
class="relative z-50">

    <!-- Backdrop Overlay -->
    <div x-show="modalOpen"
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="dismissModal()"
         class="fixed inset-0 bg-[#2B3326]/60 backdrop-blur-xs transition-opacity"
         style="display: none;"></div>

    <!-- Modal Box -->
    <div x-show="modalOpen"
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
         class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4"
         style="display: none;">

        <div @click.away="dismissModal()" class="bg-white rounded-3xl max-w-md w-full shadow-2xl border border-neutral-200 overflow-hidden relative">
            <!-- Close Button -->
            <button type="button"
                    @click="dismissModal()"
                    aria-label="Close"
                    class="absolute top-4 right-4 w-8 h-8 rounded-full bg-neutral-100 hover:bg-neutral-200 text-[#2B3326] flex items-center justify-center font-bold text-sm cursor-pointer transition-colors z-10">
                ✕
            </button>

            <!-- Brand Header -->
            <div class="bg-[#384230] p-6 text-center text-white relative">
                <img src="{{ asset('images/logo.png') }}" alt="Menahem" class="w-12 h-12 mx-auto object-contain mb-2">
                <h3 class="font-serif text-xl font-bold tracking-wide">Would you like to sign in?</h3>
                <p class="text-xs text-[#B5C1A5] mt-1 font-medium">Comfort, Style &amp; Beauty in Every Detail</p>
            </div>

            <!-- Tab 1: Four Primary Options (Sign In, Create Account, Continue with Google, Continue as Guest) -->
            <div x-show="authTab === 'options'" class="p-6 sm:p-8 space-y-3">
                <p class="text-xs text-center text-[#5C6654] font-medium mb-1">
                    Choose how you would like to continue:
                </p>

                <!-- 1. Sign In -->
                <button type="button"
                        @click="authTab = 'login'"
                        class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl bg-[#384230] hover:bg-[#2C3424] text-white text-xs sm:text-sm font-bold shadow-xs transition-all cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg>
                    <span>Sign In</span>
                </button>

                <!-- 2. Create Account -->
                <button type="button"
                        @click="authTab = 'register'"
                        class="w-full flex items-center justify-center gap-2 py-3 px-4 rounded-xl bg-[#FAF8F5] hover:bg-[#F0EDE6] text-[#2B3326] border border-[#384230]/25 text-xs sm:text-sm font-bold shadow-2xs transition-all cursor-pointer">
                    <svg class="w-4 h-4 text-[#384230]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                    <span>Create Account</span>
                </button>

                <!-- 3. Continue with Google -->
                <a href="{{ request()->routeIs('checkout.index') ? route('auth.google', ['source' => 'checkout', 'redirect' => request()->getRequestUri()]) : route('auth.google', ['source' => 'modal', 'redirect' => request()->getRequestUri()]) }}"
                   class="w-full flex items-center justify-center gap-3 py-3 px-4 rounded-xl border border-neutral-300 bg-white hover:bg-neutral-50 text-[#2B3326] text-xs sm:text-sm font-bold shadow-2xs transition-all hover:shadow-xs">
                    <svg class="w-4 h-4" viewBox="0 0 24 24">
                        <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                        <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                        <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                        <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                    </svg>
                    <span>Continue with Google</span>
                </a>

                <div class="relative flex py-1.5 items-center">
                    <div class="flex-grow border-t border-neutral-200"></div>
                    <span class="flex-shrink mx-3 text-[11px] uppercase tracking-wider text-neutral-400 font-semibold">Or</span>
                    <div class="flex-grow border-t border-neutral-200"></div>
                </div>

                <!-- 4. Continue as Guest (Final option) -->
                <button type="button"
                        @click="continueAsGuest()"
                        class="w-full py-3 px-4 rounded-xl border border-neutral-300 text-[#2B3326] hover:bg-neutral-50 text-xs sm:text-sm font-bold transition-colors cursor-pointer flex items-center justify-center gap-2">
                    <span>Continue as Guest</span>
                    <span class="text-neutral-400">&rarr;</span>
                </button>

                <p class="text-[11px] text-center text-[#5C6654] pt-0.5">
                    Browse temporarily as a Guest User for this session and proceed to checkout whenever you're ready.
                </p>
            </div>

            <!-- Tab 2: Customer Email / Username Login -->
            <div x-show="authTab === 'login'" class="p-6 sm:p-8 space-y-4">
                @if($hasAuthErrors && old('auth_flow') !== 'register')
                    <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form action="{{ route('customer.login.submit') }}" method="POST" class="space-y-4">
                    @csrf
                    <input type="hidden" name="auth_flow" value="login">
                    <div>
                        <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Email Address / Username</label>
                        <input type="text" name="email" value="{{ old('auth_flow') !== 'register' ? old('email') : '' }}" required placeholder="aditi@example.com"
                               class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Password</label>
                        <input type="password" name="password" required placeholder="••••••••"
                               class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
                    </div>

                    <div class="flex items-center justify-between text-xs">
                        <label class="inline-flex items-center gap-2 cursor-pointer text-[#5C6654]">
                            <input type="checkbox" name="remember" class="w-4 h-4 rounded text-[#74826B] focus:ring-[#74826B]">
                            <span>Remember me</span>
                        </label>
                    </div>

                    <button type="submit"
                            class="w-full py-3 rounded-xl bg-[#384230] hover:bg-[#2C3424] text-white text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer">
                        Sign In
                    </button>
                </form>

                <div class="pt-2 text-center text-xs space-y-2">
                    <p class="text-[#5C6654]">
                        Don't have an account?
                        <button type="button" @click="authTab = 'register'" class="text-[#74826B] font-bold hover:underline cursor-pointer">Create Account</button>
                    </p>
                    <p>
                        <button type="button" @click="authTab = 'options'" class="text-[#5C6654] hover:text-[#2B3326] underline font-medium cursor-pointer">
                            &larr; Back to options
                        </button>
                    </p>
                </div>
            </div>

            <!-- Tab 3: Create Account (Email OTP Flow) -->
            <div x-show="authTab === 'register'" class="p-6 sm:p-8 space-y-4">
                @if($hasAuthErrors && old('auth_flow') === 'register')
                    <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                        {{ $errors->first() }}
                    </div>
                @endif

                <form action="{{ route('customer.register.submit') }}" method="POST" class="space-y-4">
                    @csrf
                    <input type="hidden" name="auth_flow" value="register">
                    <div>
                        <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Email Address / Username</label>
                        <input type="email" name="email" value="{{ old('auth_flow') === 'register' ? old('email') : '' }}" required placeholder="priya@example.com"
                               class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Password (Min. 8 characters)</label>
                        <input type="password" name="password" required minlength="8" placeholder="••••••••"
                               class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-[#2B3326] uppercase tracking-wider mb-1.5">Confirm Password</label>
                        <input type="password" name="password_confirmation" required minlength="8" placeholder="••••••••"
                               class="w-full px-4 py-2.5 rounded-lg border border-neutral-200 text-sm focus:outline-none focus:ring-2 focus:ring-[#74826B]/20 focus:border-[#74826B]">
                    </div>

                    <button type="submit"
                            class="w-full py-3 rounded-xl bg-[#384230] hover:bg-[#2C3424] text-white text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer">
                        Continue
                    </button>
                </form>

                <div class="pt-2 text-center text-xs space-y-2">
                    <p class="text-[#5C6654]">
                        Already have an account?
                        <button type="button" @click="authTab = 'login'" class="text-[#74826B] font-bold hover:underline cursor-pointer">Sign In</button>
                    </p>
                    <p>
                        <button type="button" @click="authTab = 'options'" class="text-[#5C6654] hover:text-[#2B3326] underline font-medium cursor-pointer">
                            &larr; Back to options
                        </button>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
