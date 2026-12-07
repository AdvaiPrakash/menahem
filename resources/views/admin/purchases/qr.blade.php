@extends('admin.layouts.app')

@section('title', 'Print QR Labels')
@section('header_title', $purchase ? "QR Labels — {$purchase->purchase_number}" : "QR Label — {$product->name}")

@section('header_actions')
    <button type="button"
            onclick="window.print()"
            class="px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
        Print Labels
    </button>
    @if($purchase)
        <a href="{{ route('admin.purchases.show', $purchase) }}"
           class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100">
            &larr; Back to Purchase
        </a>
    @elseif($product)
        <a href="{{ route('admin.products.index') }}"
           class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100">
            &larr; Back to Products
        </a>
    @endif
@endsection

@section('content')
<style>
@media print {
    aside, header, .no-print {
        display: none !important;
    }
    main {
        padding: 0 !important;
        max-width: 100% !important;
    }
    .qr-grid {
        display: grid !important;
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: 12px !important;
    }
    .qr-card {
        break-inside: avoid;
        page-break-inside: avoid;
        border: 1px solid #222 !important;
    }
}
</style>

<div class="space-y-4">
    <!-- Mode Switcher (hidden on print) -->
    <div class="no-print bg-white border border-neutral-200 p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-neutral-900">
                {{ $mode === 'unit' ? 'Unit-Level QR Labels (1 per physical item)' : 'Product-Level QR Labels (1 per product model)' }}
            </p>
            <p class="text-[11px] text-neutral-500 mt-0.5">
                Showing {{ count($labels) }} unique QR label(s). Scanning any code resolves directly to the product/unit record.
            </p>
        </div>

        <div class="flex items-center gap-2">
            @if($purchase)
                <a href="{{ route('admin.purchases.qr', ['purchase' => $purchase, 'mode' => 'unit']) }}"
                   class="px-3 py-1.5 text-xs font-bold uppercase tracking-wider border {{ $mode === 'unit' ? 'bg-neutral-900 text-white border-neutral-900' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-100' }}">
                    Unit-Level QRs
                </a>
                <a href="{{ route('admin.purchases.qr', ['purchase' => $purchase, 'mode' => 'product']) }}"
                   class="px-3 py-1.5 text-xs font-bold uppercase tracking-wider border {{ $mode === 'product' ? 'bg-neutral-900 text-white border-neutral-900' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-100' }}">
                    Product-Level QRs
                </a>
            @elseif($product)
                <a href="{{ route('admin.products.qr', ['product' => $product, 'mode' => 'product']) }}"
                   class="px-3 py-1.5 text-xs font-bold uppercase tracking-wider border {{ $mode === 'product' ? 'bg-neutral-900 text-white border-neutral-900' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-100' }}">
                    Product QR
                </a>
                <a href="{{ route('admin.products.qr', ['product' => $product, 'mode' => 'unit']) }}"
                   class="px-3 py-1.5 text-xs font-bold uppercase tracking-wider border {{ $mode === 'unit' ? 'bg-neutral-900 text-white border-neutral-900' : 'bg-white text-neutral-700 border-neutral-300 hover:bg-neutral-100' }}">
                    In-Stock Unit QRs
                </a>
            @endif
        </div>
    </div>

    @if(count($labels) === 0)
        <div class="bg-white border border-neutral-200 p-8 text-center text-xs text-neutral-500">
            No unit-level QR codes are available for this selection yet. Record a purchase entry to generate unit-level QR codes, or switch to Product QR.
        </div>
    @else
        <div class="qr-grid grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
            @foreach($labels as $label)
                <div class="qr-card bg-white border border-neutral-300 p-4 flex flex-col items-center text-center gap-2">
                    <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">MENAHEM</p>
                    <div class="p-1.5 border border-neutral-200 bg-white">
                        {!! $label['svg'] !!}
                    </div>
                    <div class="w-full space-y-0.5">
                        <p class="text-xs font-bold text-neutral-900 truncate">{{ $label['title'] }}</p>
                        <p class="text-[10px] text-neutral-500 truncate">{{ $label['subtitle'] }}</p>
                        <p class="text-[11px] font-mono font-bold text-neutral-900 bg-neutral-100 py-1 px-2 border border-neutral-200 mt-1">
                            {{ $label['code'] }}
                        </p>
                        <p class="text-[10px] text-neutral-500 pt-1">{{ $label['meta'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
