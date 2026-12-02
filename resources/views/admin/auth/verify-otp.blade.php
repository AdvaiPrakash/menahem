<!DOCTYPE html>
<html lang="en" class="h-full bg-white">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Verify OTP | Menahem Administration</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700;900&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        * {
            font-family: 'Roboto', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif !important;
            border-radius: 0px !important;
        }
    </style>
</head>
<body class="h-full flex items-center justify-center p-4 bg-[#F8F9FA] text-neutral-900">
    <div class="w-full max-w-sm">
        <div class="text-center mb-6">
            <a href="{{ route('home') }}" class="inline-block">
                <img src="{{ asset('images/logo.png') }}" alt="Menahem" class="w-16 h-16 object-contain mx-auto">
            </a>
            <h1 class="tracking-widest text-xl font-black text-neutral-900 mt-3 uppercase">MENAHEM</h1>
            <p class="text-[10px] tracking-widest uppercase text-neutral-500 font-bold mt-0.5">Two-Step Admin Verification</p>
        </div>

        <div class="bg-white border border-neutral-300 p-6 sm:p-7 shadow-xs">
            <p class="text-xs text-neutral-600 mb-4 leading-relaxed">
                Enter the 6-digit OTP sent to <strong class="text-neutral-900">{{ $maskedEmail }}</strong>.
                <br>Code expires in {{ $expiresInMinutes }} minutes.
            </p>

            @if(session('success'))
                <div class="mb-4 p-3 bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs font-medium">
                    {{ session('success') }}
                </div>
            @endif

            @if($errors->any())
                <div class="mb-4 p-3 bg-rose-50 border border-rose-300 text-rose-800 text-xs font-medium">
                    {{ $errors->first() }}
                </div>
            @endif

            <form action="{{ route('admin.login.verify.submit') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label for="otp" class="block text-[11px] font-bold uppercase tracking-wider text-neutral-700 mb-1">
                        6-Digit Verification OTP
                    </label>
                    <input type="text" id="otp" name="otp" maxlength="6" inputmode="numeric" autocomplete="one-time-code" required autofocus
                           class="w-full px-3 py-2.5 bg-white border border-neutral-300 text-neutral-900 text-center text-lg font-mono font-bold tracking-[0.4em] focus:outline-none focus:border-neutral-900 focus:ring-1 focus:ring-neutral-900"
                           placeholder="••••••">
                </div>

                <button type="submit"
                        class="w-full py-2.5 px-4 bg-neutral-900 hover:bg-neutral-800 text-white font-bold text-xs uppercase tracking-wider transition-all cursor-pointer border border-neutral-900">
                    Verify &amp; Enter Dashboard
                </button>
            </form>

            <div class="mt-5 pt-4 border-t border-neutral-200 flex items-center justify-between text-xs"
                 x-data="{ cooldown: {{ (int) $cooldownRemaining }} }"
                 x-init="if (cooldown > 0) { const t = setInterval(() => { if (cooldown > 0) { cooldown--; } else { clearInterval(t); } }, 1000); }">
                <form action="{{ route('admin.login.resend') }}" method="POST">
                    @csrf
                    <button type="submit"
                            :disabled="cooldown > 0"
                            class="font-bold text-neutral-800 hover:underline disabled:opacity-50 cursor-pointer">
                        <span x-show="cooldown === 0">Resend OTP</span>
                        <span x-show="cooldown > 0" x-cloak x-text="`Resend in ${cooldown}s`"></span>
                    </button>
                </form>

                <a href="{{ route('admin.login') }}" class="text-neutral-500 hover:text-neutral-900">
                    &larr; Back to Sign In
                </a>
            </div>
        </div>
    </div>
</body>
</html>
