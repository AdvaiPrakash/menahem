<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>403 · Unauthorized</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-[#FBFBF9] text-[#2B3326] flex items-center justify-center p-6">
    <div class="max-w-md w-full bg-white rounded-2xl border border-neutral-200 shadow-sm p-8 text-center space-y-5">
        <div class="text-xs font-bold uppercase tracking-widest text-[#74826B]">Error 403</div>
        <h1 class="text-2xl font-serif font-bold text-[#2B3326]">Access Restricted</h1>
        <p class="text-sm text-[#5C6654]">
            {{ $exception->getMessage() ?: 'You do not have permission to access this page.' }}
        </p>
        <p class="text-xs text-neutral-500">
            If you are currently signed in as a customer on the storefront, please sign in through the Admin Login page with a staff account.
        </p>
        <div class="pt-2 flex flex-col sm:flex-row gap-3 justify-center">
            <a href="{{ route('admin.login') }}"
               class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl bg-[#384230] hover:bg-[#2C3424] text-white text-xs font-bold uppercase tracking-wider transition-colors">
                Admin Login
            </a>
            <a href="{{ route('home') }}"
               class="inline-flex items-center justify-center px-5 py-2.5 rounded-xl border border-neutral-300 hover:bg-neutral-100 text-[#2B3326] text-xs font-bold uppercase tracking-wider transition-colors">
                Return to Storefront
            </a>
        </div>
    </div>
</body>
</html>
