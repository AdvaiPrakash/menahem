@extends('admin.layouts.app')

@section('title', 'Manage Products')
@section('header_title', 'Products Catalog')

@section('header_actions')
    @if(auth()->user()->canEditContent())
    <a href="{{ route('admin.products.create') }}"
       class="inline-flex items-center gap-2 px-3.5 py-2 rounded-none bg-neutral-900 hover:bg-black text-white text-xs font-semibold uppercase tracking-wider transition-all shadow-none">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        <span>Add Product</span>
    </a>
    @endif
@endsection

@section('content')
<div x-data="{
    stockModalOpen: false,
    stockProductId: null,
    stockProductName: '',
    stockQty: 0,
    stockReason: '',
    barcodeModalOpen: false,
    barcodeProductId: null,
    barcodeProductName: '',
    barcodeCode: '',
    barcodeQty: 1,
    barcodeSize: 'medium',
    barcodeMargin: 4,
    barcodeGap: 3,
    openBarcodeModal(id, name, code) {
        this.barcodeProductId = id;
        this.barcodeProductName = name;
        this.barcodeCode = code;
        this.barcodeQty = 1;
        this.barcodeSize = 'medium';
        this.barcodeMargin = 4;
        this.barcodeGap = 3;
        this.barcodeModalOpen = true;
        this.$nextTick(() => this.renderModalBarcode());
    },
    renderModalBarcode() {
        if (window.JsBarcode && this.$refs.modalBarcodeSvg && this.barcodeCode) {
            window.JsBarcode(this.$refs.modalBarcodeSvg, this.barcodeCode, {
                format: 'CODE128',
                width: 2,
                height: 52,
                displayValue: false,
                margin: 4
            });
        }
    },
    barcodePrintUrl() {
        const qty = Math.max(1, Math.min(500, Number(this.barcodeQty) || 1));
        return `/admin/products/${this.barcodeProductId}/barcode?qty=${qty}&size=${this.barcodeSize}&margin=${this.barcodeMargin}&gap=${this.barcodeGap}`;
    },
    barcodePdfUrl() {
        const qty = Math.max(1, Math.min(500, Number(this.barcodeQty) || 1));
        return `/admin/products/${this.barcodeProductId}/barcode/pdf?qty=${qty}&size=${this.barcodeSize}&margin=${this.barcodeMargin}&gap=${this.barcodeGap}`;
    }
}">
    <!-- Filter & Search Bar -->
    <div class="bg-white p-4 rounded-none border border-neutral-200 shadow-none mb-6">
        <form method="GET" action="{{ route('admin.products.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Search Products</label>
                <div class="relative">
                    <input type="text" name="search" value="{{ $search }}" placeholder="Name, SKU, barcode..."
                           class="w-full pl-9 pr-3 py-2 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                    <svg class="w-4 h-4 text-neutral-400 absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Category</label>
                <select name="category" class="w-full px-3 py-2 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                    <option value="">All Categories</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->slug }}" {{ $selectedCategory === $cat->slug ? 'selected' : '' }}>
                            {{ $cat->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Stock Availability</label>
                <select name="stock" class="w-full px-3 py-2 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                    <option value="">All Stock</option>
                    <option value="in_stock" {{ $stockFilter === 'in_stock' ? 'selected' : '' }}>In Stock</option>
                    <option value="out_of_stock" {{ $stockFilter === 'out_of_stock' ? 'selected' : '' }}>Out of Stock</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Visibility</label>
                <select name="visibility" class="w-full px-3 py-2 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                    <option value="">All Products</option>
                    <option value="active" {{ ($visibilityFilter ?? '') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ ($visibilityFilter ?? '') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 py-2 px-4 rounded-none bg-neutral-900 hover:bg-black text-white text-xs font-semibold uppercase tracking-wider transition-colors cursor-pointer">
                    Filter
                </button>
                <a href="{{ route('admin.products.index') }}" class="py-2 px-3 rounded-none border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-semibold uppercase tracking-wider transition-colors text-center">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Responsive Content: Stacked Cards on Mobile, Real Table on Desktop -->
    <div class="bg-white rounded-none border border-neutral-200 shadow-none overflow-hidden">
        <!-- Desktop Table View (Hidden on mobile) -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left text-sm text-neutral-600">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[11px] uppercase font-bold tracking-wider text-neutral-500">
                    <tr>
                        <th class="px-4 py-3.5">Product</th>
                        <th class="px-4 py-3.5">Category</th>
                        <th class="px-4 py-3.5">Price / Cost</th>
                        <th class="px-4 py-3.5">Stock Qty</th>
                        <th class="px-4 py-3.5">Visibility</th>
                        <th class="px-4 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($products as $product)
                    @php
                        $missing = $product->missingInformation();
                        $isActive = (bool) ($product->is_active ?? true);
                    @endphp
                    <tr class="hover:bg-neutral-50 transition-colors">
                        <td class="px-4 py-4">
                            <div class="flex items-start gap-3">
                                <img src="{{ $product->image ?: '/images/products/bedsheet-set.webp' }}" alt="{{ $product->name }}" class="w-12 h-12 rounded-none object-cover bg-neutral-100 shrink-0 border border-neutral-200">
                                <div class="min-w-0">
                                    <span class="font-semibold text-neutral-900 block">{{ $product->name }}</span>
                                    <span class="text-[11px] text-neutral-500 block">
                                        ID #{{ $product->id }}
                                        @if($product->barcode) • {{ $product->barcode }} @endif
                                        @if($product->sku) • {{ $product->sku }} @endif
                                    </span>
                                    @if(count($missing) > 0)
                                        <div class="mt-1 flex flex-wrap items-center gap-1">
                                            <span class="px-1.5 py-0.5 text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                                Incomplete: {{ implode(', ', $missing) }}
                                            </span>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-4 text-xs font-medium text-neutral-700">
                            {{ $product->category ?: 'Uncategorized' }}
                        </td>
                        <td class="px-4 py-4 text-xs">
                            <span class="font-bold text-neutral-900">{{ $product->numeric_price > 0 ? $product->formatted_price : 'Not Set' }}</span>
                            @if($product->cost_price !== null)
                                <span class="text-[11px] text-neutral-500 block">Cost: ₹{{ number_format((float) $product->cost_price, 2) }}</span>
                            @elseif($product->original_price)
                                <span class="text-[11px] text-neutral-400 block">{{ $product->original_price }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-4">
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-bold {{ $product->stock_quantity <= 0 ? 'text-rose-700' : ($product->isLowStock() ? 'text-amber-700' : 'text-neutral-900') }}">
                                    {{ (int) $product->stock_quantity }}
                                </span>
                                @if(auth()->user()->canEditContent())
                                    <button type="button"
                                            @click="stockProductId = {{ $product->id }}; stockProductName = @js($product->name); stockQty = {{ (int) $product->stock_quantity }}; stockReason = ''; stockModalOpen = true"
                                            class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider border border-neutral-300 bg-white hover:bg-neutral-900 hover:text-white text-neutral-700 cursor-pointer">
                                        Edit
                                    </button>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-4">
                            @if(auth()->user()->canEditContent())
                                <form action="{{ route('admin.products.toggle-active', $product) }}" method="POST" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit"
                                            class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider border cursor-pointer transition-colors {{ $isActive ? 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100' : 'bg-neutral-100 text-neutral-600 border-neutral-300 hover:bg-neutral-200' }}">
                                        {{ $isActive ? 'Active' : 'Inactive' }}
                                    </button>
                                </form>
                            @else
                                <span class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider border {{ $isActive ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-neutral-100 text-neutral-600 border-neutral-300' }}">
                                    {{ $isActive ? 'Active' : 'Inactive' }}
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-4 text-right">
                            <div class="flex items-center justify-end gap-1.5">
                                <button type="button"
                                        @click="openBarcodeModal({{ $product->id }}, @js($product->name), @js($product->barcodeValue()))"
                                        class="px-2 py-1 rounded-none bg-white hover:bg-neutral-100 text-neutral-700 text-[11px] font-semibold border border-neutral-300 cursor-pointer"
                                        title="Generate / Print Barcode">
                                    Barcode
                                </button>
                                @if(auth()->user()->canEditContent())
                                <a href="{{ route('admin.products.edit', $product) }}"
                                   class="px-2.5 py-1 rounded-none bg-neutral-100 hover:bg-neutral-900 hover:text-white text-neutral-800 text-[11px] font-semibold transition-colors border border-neutral-300">
                                    Edit
                                </a>
                                <form action="{{ route('admin.products.destroy', $product) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete this product?');" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-2.5 py-1 rounded-none bg-rose-50 hover:bg-rose-700 hover:text-white text-rose-700 text-[11px] font-semibold transition-colors border border-rose-200 cursor-pointer">
                                        Delete
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-5 py-12 text-center text-neutral-400">
                            No products match your criteria.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Mobile Stacked Card View (Shown on screens < md) -->
        <div class="block md:hidden divide-y divide-neutral-200">
            @forelse($products as $product)
            @php
                $missing = $product->missingInformation();
                $isActive = (bool) ($product->is_active ?? true);
            @endphp
            <div class="p-4 space-y-3">
                <div class="flex items-start gap-3">
                    <img src="{{ $product->image ?: '/images/products/bedsheet-set.webp' }}" alt="{{ $product->name }}" class="w-16 h-16 rounded-none object-cover bg-neutral-100 shrink-0 border border-neutral-200">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-neutral-500 uppercase">{{ $product->category ?: 'Uncategorized' }}</span>
                            <span class="px-2 py-0.5 text-[10px] font-bold border {{ $isActive ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-neutral-100 text-neutral-600 border-neutral-300' }}">
                                {{ $isActive ? 'Active' : 'Inactive' }}
                            </span>
                        </div>
                        <h3 class="font-bold text-neutral-900 text-sm mt-0.5">{{ $product->name }}</h3>
                        <p class="text-xs text-neutral-500">Stock: <strong class="text-neutral-900">{{ (int) $product->stock_quantity }}</strong> • {{ $product->numeric_price > 0 ? $product->formatted_price : 'Price Not Set' }}</p>
                        @if(count($missing) > 0)
                            <p class="mt-1 text-[10px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 px-1.5 py-0.5">
                                Incomplete: {{ implode(', ', $missing) }}
                            </p>
                        @endif
                    </div>
                </div>

                <!-- Mobile Action Bar -->
                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-neutral-200">
                    <button type="button"
                            @click="openBarcodeModal({{ $product->id }}, @js($product->name), @js($product->barcodeValue()))"
                            class="text-xs font-semibold text-neutral-700 underline cursor-pointer">
                        Barcode
                    </button>
                    @if(auth()->user()->canEditContent())
                    <div class="flex items-center gap-2">
                        <button type="button"
                                @click="stockProductId = {{ $product->id }}; stockProductName = @js($product->name); stockQty = {{ (int) $product->stock_quantity }}; stockReason = ''; stockModalOpen = true"
                                class="px-2.5 py-1 border border-neutral-300 text-xs font-semibold text-neutral-700">
                            Stock
                        </button>
                        <a href="{{ route('admin.products.edit', $product) }}" class="px-3 py-1 rounded-none bg-neutral-100 text-neutral-800 text-xs font-semibold border border-neutral-300">
                            Edit
                        </a>
                    </div>
                    @endif
                </div>
            </div>
            @empty
            <div class="p-8 text-center text-sm text-neutral-400">
                No products match your criteria.
            </div>
            @endforelse
        </div>

        @if($products->hasPages())
        <div class="p-4 border-t border-neutral-200 bg-neutral-50">
            {{ $products->links() }}
        </div>
        @endif
    </div>

    <!-- Barcode Action Modal -->
    <div x-show="barcodeModalOpen"
         x-cloak
         @keydown.escape.window="barcodeModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
        <div @click.outside="barcodeModalOpen = false" class="bg-white border border-neutral-300 w-full max-w-md p-5 space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-200 pb-2.5">
                <div>
                    <h3 class="text-sm font-bold text-neutral-900">Product Barcode Labels</h3>
                    <p class="text-[11px] text-neutral-500 truncate max-w-[290px]" x-text="barcodeProductName"></p>
                </div>
                <button type="button" @click="barcodeModalOpen = false" class="text-neutral-400 hover:text-neutral-900 font-bold text-sm cursor-pointer">✕</button>
            </div>

            <div class="border border-neutral-200 bg-neutral-50 p-4 text-center space-y-1.5">
                <p class="text-xs font-bold text-neutral-900 truncate" x-text="barcodeProductName"></p>
                <div class="flex justify-center bg-white border border-neutral-200 py-2 px-3">
                    <svg x-ref="modalBarcodeSvg" class="max-w-full h-14"></svg>
                </div>
                <p class="font-mono text-xs font-bold tracking-wider text-neutral-800" x-text="barcodeCode"></p>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="col-span-2 sm:col-span-1">
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Quantity</label>
                    <input type="number" min="1" max="500" x-model.number="barcodeQty"
                           class="w-full px-2.5 py-2 border border-neutral-300 text-xs font-bold text-neutral-900">
                </div>
                <div class="col-span-2 sm:col-span-1">
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Label Size</label>
                    <select x-model="barcodeSize" class="w-full px-2 py-2 border border-neutral-300 text-xs text-neutral-900">
                        <option value="small">Small</option>
                        <option value="medium">Medium</option>
                        <option value="large">Large</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Margin (mm)</label>
                    <input type="number" min="0" max="15" x-model.number="barcodeMargin"
                           class="w-full px-2.5 py-2 border border-neutral-300 text-xs text-neutral-900">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Spacing (mm)</label>
                    <input type="number" min="1" max="15" x-model.number="barcodeGap"
                           class="w-full px-2.5 py-2 border border-neutral-300 text-xs text-neutral-900">
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-neutral-200">
                <button type="button" @click="barcodeModalOpen = false" class="px-3 py-2 border border-neutral-300 text-xs font-semibold text-neutral-700 cursor-pointer">
                    Close
                </button>
                <a :href="barcodePdfUrl()"
                   class="px-3.5 py-2 border border-neutral-900 bg-white hover:bg-neutral-100 text-neutral-900 text-xs font-bold uppercase cursor-pointer">
                    Download PDF
                </a>
                <a :href="barcodePrintUrl()" target="_blank"
                   class="px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase cursor-pointer">
                    Print (<span x-text="Math.max(1, Math.min(500, Number(barcodeQty) || 1))"></span>)
                </a>
            </div>
        </div>
    </div>

    <!-- Direct Stock Edit Modal -->
    <div x-show="stockModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
        <div class="bg-white border border-neutral-300 w-full max-w-sm p-5 space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-200 pb-2">
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Edit Stock Quantity</h3>
                    <p class="text-[11px] text-neutral-500 mt-0.5" x-text="stockProductName"></p>
                </div>
                <button type="button" @click="stockModalOpen = false" class="text-neutral-500 hover:text-neutral-900 text-lg leading-none cursor-pointer">&times;</button>
            </div>

            <form :action="`/admin/products/${stockProductId}/stock`" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Updated Stock Quantity *</label>
                    <input type="number" name="stock_quantity" x-model="stockQty" min="0" required
                           class="w-full px-3 py-2 text-sm font-bold border border-neutral-300 focus:outline-none focus:border-neutral-900">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Adjustment Reason (Optional)</label>
                    <input type="text" name="reason" x-model="stockReason" placeholder="e.g. Physical stock count"
                           class="w-full px-3 py-2 text-xs border border-neutral-300 focus:outline-none focus:border-neutral-900">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-neutral-200">
                    <button type="button" @click="stockModalOpen = false" class="px-4 py-2 border border-neutral-300 text-xs font-semibold text-neutral-700 cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" class="px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                        Save Stock
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js" defer></script>
@endsection
