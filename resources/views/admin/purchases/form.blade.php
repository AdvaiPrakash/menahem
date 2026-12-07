@extends('admin.layouts.app')

@php
    $isEdit = $purchase !== null;
@endphp

@section('title', $isEdit ? "Edit Purchase {$purchase->purchase_number}" : 'Purchase Entry')
@section('header_title', $isEdit ? "Edit Purchase — {$purchase->purchase_number}" : 'Purchase Entry')

@section('header_actions')
    <a href="{{ route('admin.purchases.index') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100 transition-colors">
        Purchases List
    </a>
    @if($isEdit)
        <a href="{{ route('admin.purchases.show', $purchase) }}"
           class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100 transition-colors">
            View Details
        </a>
    @endif
@endsection

@section('content')
@php
    $initialItems = old('items');
    if (!is_array($initialItems) && $isEdit) {
        $initialItems = $purchase->items->map(static fn ($item): array => [
            'product_id' => $item->product_id,
            'product_details' => $item->product_details ?? '',
            'cost_price' => (float) $item->cost_price,
            'quantity' => (int) $item->quantity,
        ])->toArray();
    }
    if (!is_array($initialItems) || count($initialItems) === 0) {
        $initialItems = [
            ['product_id' => '', 'product_details' => '', 'cost_price' => '', 'quantity' => 1],
        ];
    }

    $initialVendorId = old('vendor_id', $purchase?->vendor_id ?? '');
    $initialVendorName = old('vendor_name', $purchase?->vendor_name ?? '');
    $initialVendorGst = old('vendor_gst', $purchase?->vendor_gst ?? '');
    $initialVendorPhone = old('vendor_phone', $purchase?->vendor_phone ?? '');
    $initialVendorAddress = old('vendor_address', $purchase?->vendor_address ?? '');
    $initialDate = old('purchase_date', $purchase?->purchase_date?->format('Y-m-d') ?? now()->format('Y-m-d'));
    $initialMethod = old('payment_method', $purchase?->payment_method ?? 'Cash');
    $initialPaid = old('amount_paid', $purchase ? (string) $purchase->amount_paid : '0');
    $initialNotes = old('notes', $purchase?->notes ?? '');
@endphp

<div x-data="purchaseEntryForm()" class="flex flex-col lg:min-h-[calc(100vh-8.5rem)]">
    <form action="{{ $isEdit ? route('admin.purchases.update', $purchase) : route('admin.purchases.store') }}"
          method="POST"
          @submit="handleFormSubmit($event)"
          class="flex flex-col flex-1 min-h-0 gap-4">
        @csrf
        @if($isEdit)
            @method('PUT')
        @else
            <input type="hidden" name="submission_token" value="{{ old('submission_token', $submissionToken) }}">
        @endif

        <div x-show="formError" x-cloak class="shrink-0 p-3 bg-rose-50 border border-rose-300 text-rose-800 text-xs font-semibold flex items-center justify-between gap-2">
            <span x-text="formError"></span>
            <button type="button" @click="formError = ''" class="text-rose-600 font-bold px-1 cursor-pointer">&times;</button>
        </div>

        <div class="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">

            <!-- LEFT COLUMN: Purchase Product Entry -->
            <div class="lg:col-span-7 flex flex-col bg-white border border-neutral-200">
                <div class="px-4 sm:px-5 py-3.5 border-b border-neutral-200 bg-neutral-50/80 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Purchase Product Entry</h2>
                        <p class="text-[11px] text-neutral-500 mt-0.5">Add purchased products, cost prices, and quantities. Selling prices remain unchanged.</p>
                    </div>
                    <button type="button"
                            @click="addRow()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                        <span>+ Add Product</span>
                    </button>
                </div>

                <div class="p-4 space-y-3">
                    <template x-for="(row, index) in rows" :key="row.uid">
                        <div class="p-3.5 border border-neutral-200 bg-neutral-50/40 space-y-2.5">
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                                <!-- Searchable Product Selector -->
                                <div class="sm:col-span-5 relative" @click.outside="row.dropdownOpen = false">
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Product *</label>
                                    <input type="hidden" :name="`items[${index}][product_id]`" :value="row.product_id">
                                    <button type="button"
                                            @click="toggleProductDropdown(row)"
                                            class="w-full px-3 py-2 text-xs border bg-white text-left flex items-center justify-between gap-2 focus:outline-none focus:border-neutral-900 cursor-pointer"
                                            :class="row.product_id ? 'border-neutral-300 text-neutral-900' : 'border-neutral-300 text-neutral-500'">
                                        <span class="truncate" x-text="selectedProductLabel(row)"></span>
                                        <svg class="w-3.5 h-3.5 text-neutral-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                        </svg>
                                    </button>

                                    <div x-show="row.dropdownOpen"
                                         x-cloak
                                         class="absolute left-0 right-0 mt-1 bg-white border border-neutral-300 shadow-lg z-40">
                                        <div class="p-2 border-b border-neutral-200 bg-neutral-50">
                                            <input type="text"
                                                   :id="`purchase-product-search-${row.uid}`"
                                                   x-model="row.searchQuery"
                                                   @keydown.escape.stop="row.dropdownOpen = false"
                                                   @keydown.enter.prevent="selectFirstMatch(row)"
                                                   placeholder="Search by name, SKU, or ID..."
                                                   class="w-full px-2.5 py-1.5 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                        </div>
                                        <div class="max-h-60 overflow-y-auto divide-y divide-neutral-100">
                                            <template x-for="prod in filteredProducts(row)" :key="prod.id">
                                                <button type="button"
                                                        @click="selectProduct(row, prod)"
                                                        class="w-full px-3 py-2 text-left hover:bg-neutral-100 transition-colors flex items-center justify-between gap-2 cursor-pointer"
                                                        :class="String(row.product_id) === String(prod.id) ? 'bg-neutral-100 font-bold' : ''">
                                                    <div class="min-w-0">
                                                        <p class="text-xs font-semibold text-neutral-900 truncate" x-text="prod.name"></p>
                                                        <p class="text-[10px] text-neutral-500 truncate" x-text="(prod.sku ? prod.sku + ' • ' : '') + prod.unique_code + ' • Stock: ' + prod.stock_quantity"></p>
                                                    </div>
                                                    <span class="text-[11px] font-semibold text-neutral-600 shrink-0" x-text="'Sell: ₹' + Number(prod.selling_price).toFixed(0)"></span>
                                                </button>
                                            </template>
                                            <div x-show="filteredProducts(row).length === 0" class="px-3 py-4 text-center text-xs text-neutral-400">
                                                No matching products found.
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Cost Price -->
                                <div class="sm:col-span-3">
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Cost Price (₹) *</label>
                                    <input type="number"
                                           step="0.01"
                                           min="0"
                                           :name="`items[${index}][cost_price]`"
                                           x-model.number="row.cost_price"
                                           required
                                           placeholder="0.00"
                                           class="w-full px-2.5 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                </div>

                                <!-- Quantity Purchased -->
                                <div class="sm:col-span-3">
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Qty Purchased *</label>
                                    <div class="flex items-center border border-neutral-300 bg-white">
                                        <button type="button"
                                                @click="if (row.quantity > 1) { row.quantity = Number(row.quantity) - 1; }"
                                                class="px-2.5 py-2 text-xs font-bold text-neutral-600 hover:bg-neutral-100 cursor-pointer">&minus;</button>
                                        <input type="number"
                                               :name="`items[${index}][quantity]`"
                                               x-model.number="row.quantity"
                                               min="1"
                                               required
                                               class="w-full py-2 text-xs text-center border-0 bg-white focus:outline-none">
                                        <button type="button"
                                                @click="row.quantity = (Number(row.quantity) || 0) + 1"
                                                class="px-2.5 py-2 text-xs font-bold text-neutral-600 hover:bg-neutral-100 cursor-pointer">+</button>
                                    </div>
                                </div>

                                <!-- Remove Button -->
                                <div class="sm:col-span-1 flex justify-end">
                                    <button type="button"
                                            @click="removeRow(index)"
                                            :disabled="rows.length <= 1"
                                            class="px-2.5 py-2 border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-700 hover:text-white text-xs font-bold disabled:opacity-40 cursor-pointer"
                                            title="Remove product">
                                        &times;
                                    </button>
                                </div>
                            </div>

                            <!-- Product Details + Line Total -->
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
                                <div class="sm:col-span-8">
                                    <input type="text"
                                           :name="`items[${index}][product_details]`"
                                           x-model="row.product_details"
                                           placeholder="Product details / batch / color / notes (optional)"
                                           class="w-full px-2.5 py-1.5 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                </div>
                                <div class="sm:col-span-4 text-right text-xs">
                                    <span class="text-neutral-500">Line Total:</span>
                                    <strong class="text-neutral-900 ml-1" x-text="'₹' + lineTotal(row).toFixed(2)"></strong>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center justify-between text-[11px] text-neutral-500 pt-1 border-t border-neutral-200/70">
                                <span>
                                    <template x-if="selectedProduct(row)">
                                        <span>
                                            ID: <strong class="text-neutral-700" x-text="selectedProduct(row).unique_code"></strong>
                                            &bull; Current Stock: <strong class="text-neutral-700" x-text="selectedProduct(row).stock_quantity"></strong>
                                            &bull; Selling Price: <strong class="text-neutral-700" x-text="'₹' + Number(selectedProduct(row).selling_price).toFixed(2)"></strong>
                                        </span>
                                    </template>
                                    <template x-if="!selectedProduct(row)">
                                        <span>Select a product to view current stock and ID</span>
                                    </template>
                                </span>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Left Footer Summary -->
                <div class="px-4 sm:px-5 py-3 border-t border-neutral-200 bg-neutral-50 flex items-center justify-between text-xs">
                    <span class="font-semibold text-neutral-600">
                        Total Items: <strong class="text-neutral-900" x-text="totalQuantity()"></strong>
                        (<span x-text="rows.length"></span> line<span x-show="rows.length !== 1">s</span>)
                    </span>
                    <span class="font-bold text-neutral-900 text-sm">
                        Total Purchase Amount: <span x-text="'₹' + totalAmount().toFixed(2)"></span>
                    </span>
                </div>
            </div>

            <!-- RIGHT COLUMN: Vendor Details & Payment Details -->
            <div class="lg:col-span-5 space-y-4">

                <!-- VENDOR DETAILS -->
                <div class="bg-white border border-neutral-200">
                    <div class="px-4 sm:px-5 py-3 border-b border-neutral-200 bg-neutral-50/80 flex items-center justify-between gap-2">
                        <div>
                            <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Vendor Details</h2>
                            <p class="text-[11px] text-neutral-500 mt-0.5">Select a saved vendor or enter new vendor details</p>
                        </div>
                    </div>

                    <div class="p-4 space-y-3">
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Reuse Saved Vendor</label>
                            <input type="hidden" name="vendor_id" :value="vendorId">
                            <select x-model="vendorId"
                                    @change="onVendorSelect()"
                                    class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                <option value="">+ New / Custom Vendor</option>
                                <template x-for="v in vendors" :key="v.id">
                                    <option :value="String(v.id)" x-text="v.name + (v.phone ? ' (' + v.phone + ')' : '')"></option>
                                </template>
                            </select>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Vendor Name *</label>
                                <input type="text"
                                       name="vendor_name"
                                       x-model="vendorName"
                                       required
                                       placeholder="Enter vendor name"
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">GST Number</label>
                                <input type="text"
                                       name="vendor_gst"
                                       x-model="vendorGst"
                                       placeholder="e.g. 27ABCDE1234F1Z5"
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white uppercase focus:outline-none focus:border-neutral-900">
                            </div>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Phone Number</label>
                            <input type="text"
                                   name="vendor_phone"
                                   x-model="vendorPhone"
                                   placeholder="Vendor contact number"
                                   class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Address</label>
                            <textarea name="vendor_address"
                                      x-model="vendorAddress"
                                      rows="2"
                                      placeholder="Vendor billing / warehouse address"
                                      class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900"></textarea>
                        </div>
                    </div>
                </div>

                <!-- PAYMENT DETAILS -->
                <div class="bg-white border border-neutral-200">
                    <div class="px-4 sm:px-5 py-3 border-b border-neutral-200 bg-neutral-50/80">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Purchase Payment Details</h2>
                    </div>

                    <div class="p-4 space-y-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Purchase Date *</label>
                                <input type="date"
                                       name="purchase_date"
                                       value="{{ $initialDate }}"
                                       required
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>

                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Payment Method *</label>
                                <select name="payment_method"
                                        x-model="paymentMethod"
                                        required
                                        class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                    @foreach($paymentMethods as $method)
                                        <option value="{{ $method }}">{{ $method }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="p-3 bg-neutral-50 border border-neutral-200 space-y-2">
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold text-neutral-600">Total Purchase Amount</span>
                                <span class="font-black text-neutral-900 text-sm" x-text="'₹' + totalAmount().toFixed(2)"></span>
                            </div>

                            <div class="flex items-center justify-between gap-3">
                                <label class="text-xs font-semibold text-neutral-600 shrink-0">Amount Paid (₹) *</label>
                                <div class="flex items-center gap-1.5">
                                    <input type="number"
                                           step="0.01"
                                           min="0"
                                           name="amount_paid"
                                           x-model.number="amountPaid"
                                           required
                                           class="w-32 px-2.5 py-1.5 text-xs text-right font-bold border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                    <button type="button"
                                            @click="amountPaid = Number(totalAmount().toFixed(2))"
                                            class="px-2 py-1.5 border border-neutral-300 bg-white hover:bg-neutral-100 text-[10px] font-bold uppercase tracking-wider cursor-pointer">
                                        Full
                                    </button>
                                </div>
                            </div>

                            <div class="flex items-center justify-between text-xs pt-2 border-t border-neutral-200">
                                <span class="font-bold uppercase tracking-wider text-neutral-700">Balance Amount</span>
                                <span class="font-black text-sm"
                                      :class="balanceAmount() > 0 ? 'text-rose-700' : 'text-emerald-700'"
                                      x-text="'₹' + balanceAmount().toFixed(2)"></span>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Notes (Optional)</label>
                            <textarea name="notes"
                                      rows="2"
                                      placeholder="Invoice ref, transport details, or remarks..."
                                      class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">{{ $initialNotes }}</textarea>
                        </div>

                        <button type="submit"
                                :disabled="submitting"
                                class="w-full py-3 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-widest transition-colors disabled:opacity-50 cursor-pointer">
                            <span x-show="!submitting">{{ $isEdit ? 'Update Purchase & Apply Stock Difference' : 'Save Purchase Entry & Add Stock' }}</span>
                            <span x-show="submitting" x-cloak>Saving Purchase...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
function purchaseEntryForm() {
    const productsList = @json($products);
    const vendorsList = @json($vendors);
    const initialRows = @json($initialItems);

    let uidCounter = 1;

    return {
        products: productsList,
        vendors: vendorsList,
        vendorId: @json((string) $initialVendorId),
        vendorName: @json((string) $initialVendorName),
        vendorGst: @json((string) $initialVendorGst),
        vendorPhone: @json((string) $initialVendorPhone),
        vendorAddress: @json((string) $initialVendorAddress),
        paymentMethod: @json((string) $initialMethod),
        amountPaid: Number(@json((float) $initialPaid)),
        formError: '',
        submitting: false,
        rows: initialRows.map((item) => ({
            uid: uidCounter++,
            product_id: item.product_id ? String(item.product_id) : '',
            product_details: item.product_details || '',
            cost_price: item.cost_price !== '' && item.cost_price !== null ? Number(item.cost_price) : '',
            quantity: Number(item.quantity) || 1,
            dropdownOpen: false,
            searchQuery: '',
        })),

        addRow() {
            this.rows.push({
                uid: uidCounter++,
                product_id: '',
                product_details: '',
                cost_price: '',
                quantity: 1,
                dropdownOpen: false,
                searchQuery: '',
            });
        },

        removeRow(index) {
            if (this.rows.length > 1) {
                this.rows.splice(index, 1);
            }
        },

        toggleProductDropdown(row) {
            const nextState = !row.dropdownOpen;
            this.rows.forEach((r) => { r.dropdownOpen = false; });
            row.dropdownOpen = nextState;
            if (nextState) {
                this.$nextTick(() => {
                    const input = document.getElementById(`purchase-product-search-${row.uid}`);
                    if (input) input.focus();
                });
            }
        },

        filteredProducts(row) {
            const q = (row.searchQuery || '').trim().toLowerCase();
            if (!q) return this.products;
            return this.products.filter((p) => {
                return (p.name || '').toLowerCase().includes(q)
                    || (p.sku || '').toLowerCase().includes(q)
                    || (p.unique_code || '').toLowerCase().includes(q);
            });
        },

        selectProduct(row, prod) {
            row.product_id = String(prod.id);
            row.dropdownOpen = false;
            row.searchQuery = '';
        },

        selectFirstMatch(row) {
            const matches = this.filteredProducts(row);
            if (matches.length > 0) {
                this.selectProduct(row, matches[0]);
            }
        },

        selectedProduct(row) {
            if (!row.product_id) return null;
            return this.products.find((p) => String(p.id) === String(row.product_id)) || null;
        },

        selectedProductLabel(row) {
            const p = this.selectedProduct(row);
            return p ? p.name : 'Select Product...';
        },

        onVendorSelect() {
            if (!this.vendorId) return;
            const found = this.vendors.find((v) => String(v.id) === String(this.vendorId));
            if (found) {
                this.vendorName = found.name || '';
                this.vendorGst = found.gst_number || '';
                this.vendorPhone = found.phone || '';
                this.vendorAddress = found.address || '';
            }
        },

        lineTotal(row) {
            const qty = Math.max(0, Number(row.quantity) || 0);
            const cost = Math.max(0, Number(row.cost_price) || 0);
            return qty * cost;
        },

        totalQuantity() {
            return this.rows.reduce((sum, r) => sum + (Math.max(0, Number(r.quantity) || 0)), 0);
        },

        totalAmount() {
            return this.rows.reduce((sum, r) => sum + this.lineTotal(r), 0);
        },

        balanceAmount() {
            const total = this.totalAmount();
            const paid = Math.max(0, Number(this.amountPaid) || 0);
            return Math.max(0, total - paid);
        },

        handleFormSubmit(event) {
            this.formError = '';

            if (!this.vendorName.trim()) {
                event.preventDefault();
                this.formError = 'Please enter a vendor name.';
                return;
            }

            const hasInvalidProduct = this.rows.some((r) => !r.product_id);
            if (hasInvalidProduct) {
                event.preventDefault();
                this.formError = 'Please select a product for every row.';
                return;
            }

            const hasInvalidCost = this.rows.some((r) => r.cost_price === '' || Number(r.cost_price) < 0);
            if (hasInvalidCost) {
                event.preventDefault();
                this.formError = 'Please enter a valid cost price for every product.';
                return;
            }

            const total = Number(this.totalAmount().toFixed(2));
            const paid = Number((Number(this.amountPaid) || 0).toFixed(2));
            if (paid > total) {
                event.preventDefault();
                this.formError = 'Amount paid cannot exceed the total purchase amount.';
                return;
            }

            this.submitting = true;
        },
    };
}
</script>
@endsection
