@extends('admin.layouts.app')

@section('title', "QR Identification — {$code}")
@section('header_title', 'QR Product Identification')

@section('header_actions')
    <a href="{{ route('admin.products.qr', $product) }}"
       class="px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider">
        Print QR Labels
    </a>
    <a href="{{ route('admin.products.index') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100">
        Products Catalog
    </a>
@endsection

@section('content')
<div class="max-w-3xl mx-auto bg-white border border-neutral-200 p-6 space-y-6">
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-6 pb-6 border-b border-neutral-200">
        <div class="p-2 border border-neutral-300 bg-white shrink-0">
            {!! $qrSvg !!}
        </div>
        <div class="space-y-1.5">
            <span class="inline-block px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider bg-neutral-900 text-white">
                {{ $unit ? 'Physical Stock Unit' : 'Product Model' }}
            </span>
            <h2 class="text-lg font-black text-neutral-900">{{ $product->name }}</h2>
            <p class="text-xs font-mono font-bold text-neutral-700">Scanned Code: {{ $code }}</p>
            <p class="text-xs text-neutral-500">
                Product Unique ID: <strong class="font-mono text-neutral-800">{{ $product->unique_code }}</strong>
                @if($product->sku)
                    &bull; SKU: <strong class="text-neutral-800">{{ $product->sku }}</strong>
                @endif
            </p>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
        <div class="p-4 bg-neutral-50 border border-neutral-200 space-y-2">
            <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Product &amp; Stock Status</p>
            <div class="flex justify-between">
                <span class="text-neutral-600">Category</span>
                <strong class="text-neutral-900">{{ $product->categoryItem?->name ?? $product->category ?? '—' }}</strong>
            </div>
            <div class="flex justify-between">
                <span class="text-neutral-600">Selling Price</span>
                <strong class="text-neutral-900">{{ $product->effectiveFormattedPrice() }}</strong>
            </div>
            <div class="flex justify-between">
                <span class="text-neutral-600">Available Stock</span>
                <strong class="{{ $product->stock_quantity > 0 ? 'text-emerald-700' : 'text-rose-700' }}">{{ $product->stock_quantity }} units</strong>
            </div>
        </div>

        @if($unit)
            <div class="p-4 bg-neutral-50 border border-neutral-200 space-y-2">
                <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Unit Purchase Origin</p>
                <div class="flex justify-between">
                    <span class="text-neutral-600">Unit Status</span>
                    <strong class="uppercase text-neutral-900">{{ str_replace('_', ' ', $unit->status) }}</strong>
                </div>
                @if($unit->purchase)
                    <div class="flex justify-between">
                        <span class="text-neutral-600">Purchase Ref</span>
                        <a href="{{ route('admin.purchases.show', $unit->purchase) }}" class="font-bold text-neutral-900 underline">
                            {{ $unit->purchase->purchase_number }}
                        </a>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-neutral-600">Vendor</span>
                        <strong class="text-neutral-900">{{ $unit->purchase->vendor_name }}</strong>
                    </div>
                @endif
            </div>
        @endif
    </div>

    <div class="flex flex-wrap items-center gap-3 pt-2">
        @if(auth()->user()->canEditContent())
            <a href="{{ route('admin.products.edit', $product) }}"
               class="px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider">
                Edit Product
            </a>
        @endif
        <a href="{{ route('admin.stock.index', ['search' => $product->sku ?: $product->name]) }}"
           class="px-4 py-2 border border-neutral-300 text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider">
            View in Stock Management
        </a>
    </div>
</div>
@endsection
