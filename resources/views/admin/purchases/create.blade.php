@extends('admin.layouts.app')

@section('title', 'Purchase Entry')
@section('header_title', 'Purchase Entry')

@section('header_actions')
    <a href="{{ route('admin.accounts.purchases') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100 transition-colors">
        Purchase Ledger
    </a>
    <a href="{{ route('admin.purchases.index') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-700 text-xs font-semibold uppercase tracking-wider hover:bg-neutral-100 transition-colors">
        &larr; Purchase Records
    </a>
@endsection

@section('content')
<div x-data="purchaseEntryForm()" class="flex flex-col lg:h-[calc(100vh-8.5rem)]">
    <form action="{{ route('admin.purchases.store') }}"
          method="POST"
          @submit="handleFormSubmit($event)"
          class="flex flex-col flex-1 min-h-0 gap-3.5">
        @csrf

        @if($errors->any())
            <div class="shrink-0 p-3 bg-rose-50 border border-rose-300 text-rose-800 text-xs font-semibold">
                {{ $errors->first() }}
            </div>
        @endif
        <div x-show="formError" x-cloak class="shrink-0 p-3 bg-rose-50 border border-rose-300 text-rose-800 text-xs font-semibold flex items-center justify-between gap-2">
            <span x-text="formError"></span>
            <button type="button" @click="formError = ''" class="text-rose-600 font-bold px-1 cursor-pointer">&times;</button>
        </div>

        <!-- Middle Two-Column Area -->
        <div class="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 gap-4 items-stretch">

            <!-- LEFT COLUMN: Searchable Product & Barcode Selection + Itemized Purchase Table -->
            <div class="lg:col-span-7 flex flex-col min-h-0 bg-white border border-neutral-200">
                <div class="shrink-0 px-4 sm:px-5 py-3.5 border-b border-neutral-200 bg-neutral-50/80 space-y-2.5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Purchase Items</h2>
                            <p class="text-[11px] text-neutral-500 mt-0.5">Search by name/SKU or scan a product barcode / QR code</p>
                        </div>
                        <span class="text-[11px] font-semibold text-neutral-500" x-text="`${items.length} item(s)`"></span>
                    </div>

                    <!-- Search Input + Scan Barcode Button -->
                    <div class="relative" @click.outside="searchOpen = false">
                        <div class="flex items-stretch gap-2">
                            <div class="relative flex-1">
                                <input type="text"
                                       x-ref="productSearchInput"
                                       x-model="searchQuery"
                                       @focus="searchOpen = true"
                                       @input="onPurchaseSearchInput()"
                                       @keydown.arrow-down.prevent="movePurchaseHighlight(1)"
                                       @keydown.arrow-up.prevent="movePurchaseHighlight(-1)"
                                       @keydown.enter.prevent="handleSearchEnter()"
                                       @keydown.escape.stop="searchOpen = false"
                                       placeholder="Type product name, SKU, or scan barcode (e.g. MNH-GEN-0001)..."
                                       class="w-full pl-3 pr-8 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                <button type="button"
                                        x-show="searchQuery"
                                        @click="searchQuery = ''; searchOpen = false"
                                        class="absolute right-2 top-2 text-neutral-400 hover:text-neutral-700 text-xs font-bold cursor-pointer">
                                    &times;
                                </button>
                            </div>
                            <button type="button"
                                    @click="openScannerModal()"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider shrink-0 cursor-pointer">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"/>
                                </svg>
                                <span>Scan</span>
                            </button>
                        </div>

                        <!-- Live Search Results Dropdown -->
                        <div x-show="searchOpen && searchQuery.trim().length > 0"
                             x-cloak
                             class="absolute left-0 right-0 mt-1 bg-white border border-neutral-300 shadow-lg z-40 max-h-72 overflow-y-auto divide-y divide-neutral-100">
                            <template x-for="(prod, pIdx) in filteredSearchProducts" :key="prod.id">
                                <button type="button"
                                        @click="addProductToPurchase(prod)"
                                        @mouseenter="searchHighlightedIndex = pIdx"
                                        :class="searchHighlightedIndex === pIdx ? 'bg-neutral-100' : ''"
                                        class="w-full px-3 py-2.5 text-left hover:bg-neutral-100 transition-colors flex items-center justify-between gap-3 cursor-pointer">
                                    <div class="min-w-0">
                                        <p class="text-xs font-semibold text-neutral-900 truncate" x-text="prod.name"></p>
                                        <p class="text-[10px] text-neutral-500 truncate">
                                            <span x-text="prod.barcode"></span>
                                            <span x-show="prod.sku" x-text="' • SKU: ' + prod.sku"></span>
                                            <span x-text="' • Stock: ' + prod.stock_quantity"></span>
                                        </p>
                                    </div>
                                    <div class="text-right shrink-0">
                                        <p class="text-xs font-bold text-neutral-900" x-text="'Cost ₹' + Number(prod.cost_price).toFixed(2)"></p>
                                        <p class="text-[10px] text-neutral-500" x-text="'Sell ₹' + Number(prod.selling_price).toFixed(0)"></p>
                                    </div>
                                </button>
                            </template>

                            <!-- Product Not Found -> Quick Create Prompt -->
                            <div x-show="filteredSearchProducts.length === 0" class="p-3.5 bg-amber-50/70 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p class="text-xs font-bold text-neutral-900">Product Not Found – Create New Product?</p>
                                    <p class="text-[11px] text-neutral-600">No existing product matches "<span class="font-semibold" x-text="searchQuery.trim()"></span>".</p>
                                </div>
                                <button type="button"
                                        @click="openQuickCreateModal(searchQuery.trim())"
                                        class="px-3 py-1.5 bg-neutral-900 hover:bg-black text-white text-[11px] font-bold uppercase tracking-wider cursor-pointer">
                                    Yes, Create Product
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Selected Items List -->
                <div class="flex-1 lg:overflow-y-auto p-4 space-y-2.5">
                    <div x-show="items.length === 0" class="py-12 text-center border border-dashed border-neutral-300 bg-neutral-50/40">
                        <p class="text-xs font-semibold text-neutral-600">No products added yet.</p>
                        <p class="text-[11px] text-neutral-400 mt-1">Search for a product above or scan its barcode to add it to this purchase.</p>
                    </div>

                    <template x-for="(item, index) in items" :key="item.product_id">
                        <div class="p-3 border border-neutral-200 bg-neutral-50/40 grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
                            <input type="hidden" :name="`items[${index}][product_id]`" :value="item.product_id">

                            <div class="sm:col-span-5 min-w-0">
                                <p class="text-xs font-bold text-neutral-900 truncate" x-text="item.name"></p>
                                <p class="text-[10px] text-neutral-500 truncate">
                                    <span x-text="item.barcode"></span>
                                    <span x-show="item.sku" x-text="' • ' + item.sku"></span>
                                    <span x-text="' • Current Stock: ' + item.stock_quantity"></span>
                                </p>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-0.5">Qty *</label>
                                <input type="number"
                                       min="1"
                                       :name="`items[${index}][quantity]`"
                                       x-model.number="item.quantity"
                                       @input="recalculateFromItems()"
                                       required
                                       class="w-full px-2.5 py-1.5 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>

                            <div class="sm:col-span-3">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-0.5">Cost Price (₹) *</label>
                                <input type="number"
                                       step="0.01"
                                       min="0"
                                       :name="`items[${index}][unit_cost]`"
                                       x-model.number="item.unit_cost"
                                       @input="recalculateFromItems()"
                                       required
                                       class="w-full px-2.5 py-1.5 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>

                            <div class="sm:col-span-2 flex items-center justify-between sm:justify-end gap-2 pt-3 sm:pt-0">
                                <span class="text-xs font-bold text-neutral-900" x-text="'₹' + lineTotal(item).toFixed(2)"></span>
                                <button type="button"
                                        @click="removeItem(index)"
                                        title="Remove item"
                                        class="p-1.5 text-rose-600 hover:bg-rose-50 border border-transparent hover:border-rose-200 cursor-pointer">
                                    &times;
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- RIGHT COLUMN: Vendor Details + Payment Details -->
            <div class="lg:col-span-5 flex flex-col min-h-0">
                <div class="bg-white border border-neutral-200 p-4 sm:p-5 flex flex-col gap-4 lg:max-h-full lg:overflow-y-auto">
                    <!-- Vendor Details -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between border-b border-neutral-200 pb-2">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Vendor Details</h2>
                            @if($vendors->count() > 0)
                                <select x-model="selectedVendorId"
                                        @change="applyVendor()"
                                        class="px-2 py-1 text-[11px] border border-neutral-300 bg-neutral-50 focus:outline-none focus:border-neutral-900 max-w-[180px]">
                                    <option value="">Saved Vendor...</option>
                                    @foreach($vendors as $vendor)
                                        <option value="{{ $vendor->id }}">{{ $vendor->name }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                        <input type="hidden" name="vendor_id" :value="selectedVendorId">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Vendor Name *</label>
                                <input type="text" name="supplier_name" x-model="vendor.name" required
                                       placeholder="Full Name / Vendor"
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Phone Number *</label>
                                <input type="text" name="supplier_phone" x-model="vendor.phone" required
                                       placeholder="+91..."
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Email ID (Optional)</label>
                                <input type="email" name="supplier_email" x-model="vendor.email"
                                       placeholder="vendor@example.com"
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">GSTIN (Optional)</label>
                                <input type="text" name="vendor_gstin" x-model="vendor.gstin"
                                       placeholder="27AAAAA0000A1Z5"
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900 uppercase">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Supplier Invoice #</label>
                                <input type="text" name="invoice_number" value="{{ old('invoice_number') }}"
                                       placeholder="Bill / Invoice No."
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Purchase Date *</label>
                                <input type="date" name="purchase_date" value="{{ old('purchase_date', now()->toDateString()) }}" required
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>
                        </div>
                    </div>

                    <!-- Purchase Payment Details -->
                    <div class="space-y-3 pt-2 border-t border-neutral-200">
                        <div class="flex items-center justify-between">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Payment Details</h2>
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-neutral-700 cursor-pointer">
                                <input type="checkbox" name="is_split_payment" value="1" x-model="isSplitPayment" @change="onSplitToggle()" class="accent-neutral-900">
                                <span>Split Payment</span>
                            </label>
                        </div>

                        <!-- Single Payment Mode -->
                        <div x-show="!isSplitPayment" class="space-y-2.5">
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Payment Method *</label>
                                    <select name="payment_method" x-model="paymentMethod" :disabled="isSplitPayment"
                                            class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                        <option value="Cash">Cash</option>
                                        <option value="UPI">UPI</option>
                                        <option value="Card">Card</option>
                                        <option value="Bank Transfer">Bank Transfer</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Total Paid (₹) *</label>
                                    <input type="number" step="0.01" min="0"
                                           name="total_paid"
                                           x-model="totalPaidInput"
                                           @input="totalPaidManuallyEdited = true"
                                           :disabled="isSplitPayment"
                                           class="w-full px-3 py-2 text-xs font-bold border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                </div>
                            </div>

                            <div x-show="paymentMethod !== 'Cash'">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Transaction Reference (Optional)</label>
                                <input type="text" name="payment_reference" value="{{ old('payment_reference') }}"
                                       placeholder="Optional UPI / Bank ref #"
                                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            </div>
                        </div>

                        <!-- Split Payment Mode -->
                        <div x-show="isSplitPayment" x-cloak class="space-y-2">
                            <template x-for="(split, sIdx) in splitPayments" :key="split.uid">
                                <div class="p-2.5 border border-neutral-200 bg-neutral-50/60 flex items-center gap-2">
                                    <div class="w-28 shrink-0">
                                        <select :name="`split_payments[${sIdx}][method]`"
                                                x-model="split.method"
                                                :disabled="!isSplitPayment"
                                                class="w-full px-2 py-1.5 text-xs font-semibold border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                            <option value="Cash">Cash</option>
                                            <option value="UPI">UPI</option>
                                            <option value="Card">Card</option>
                                            <option value="Bank Transfer">Bank Transfer</option>
                                        </select>
                                    </div>
                                    <div class="flex-1 relative">
                                        <span class="absolute left-2.5 top-1.5 text-xs font-bold text-neutral-400">₹</span>
                                        <input type="number" step="0.01" min="0"
                                               :name="`split_payments[${sIdx}][amount]`"
                                               x-model="split.amount"
                                               :disabled="!isSplitPayment"
                                               placeholder="0.00"
                                               class="w-full pl-6 pr-2 py-1.5 text-xs font-bold border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                                    </div>
                                    <button type="button"
                                            x-show="splitPayments.length > 1"
                                            @click="splitPayments.splice(sIdx, 1)"
                                            class="p-1.5 text-rose-600 hover:bg-rose-50 cursor-pointer">&times;</button>
                                </div>
                            </template>
                            <button type="button"
                                    @click="splitPayments.push({ uid: Date.now() + Math.random(), method: 'UPI', amount: '' })"
                                    class="text-[11px] font-bold uppercase tracking-wider text-neutral-700 hover:text-neutral-900 cursor-pointer">
                                + Add Payment Split
                            </button>
                        </div>

                        <!-- Total / Paid / Balance Due Readout -->
                        <div class="grid grid-cols-3 gap-2 p-2.5 bg-neutral-50 border border-neutral-200 text-xs">
                            <div>
                                <span class="block text-[10px] font-bold uppercase text-neutral-500">Total</span>
                                <span class="font-bold text-neutral-900" x-text="'₹' + finalTotal().toFixed(2)"></span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold uppercase text-neutral-500">Total Paid</span>
                                <span class="font-bold text-emerald-700" x-text="'₹' + effectivePaid().toFixed(2)"></span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-bold uppercase text-neutral-500">Balance Due</span>
                                <span class="font-bold" :class="balanceDue() > 0 ? 'text-rose-700' : 'text-neutral-900'" x-text="'₹' + balanceDue().toFixed(2)"></span>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Notes</label>
                            <textarea name="notes" rows="2" placeholder="Optional purchase notes..."
                                      class="w-full px-3 py-1.5 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">{{ old('notes') }}</textarea>
                        </div>

                        <label class="flex items-center gap-2 text-xs text-neutral-700 cursor-pointer">
                            <input type="checkbox" name="sync_stock" value="1" checked class="accent-neutral-900">
                            <span>Add purchased quantities to Stock Management</span>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- BOTTOM STICKY SUMMARY BAR -->
        <div class="shrink-0 bg-white border border-neutral-300 px-4 py-3 shadow-sm sticky bottom-0 z-20">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 text-xs flex-1 items-center">
                    <div>
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500">Subtotal</span>
                        <span class="text-sm font-bold text-neutral-900" x-text="'₹' + subtotal().toFixed(2)"></span>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-0.5">Discount (₹)</label>
                        <input type="number" step="0.01" min="0" name="discount_amount"
                               x-model.number="discountAmount"
                               @input="recalculateFromTotals()"
                               class="w-28 px-2 py-1 text-xs font-bold border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                    </div>
                    <div>
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500">Taxable Amount</span>
                        <span class="text-sm font-semibold text-neutral-900" x-text="'₹' + taxableAmount().toFixed(2)"></span>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-0.5">Tax / GST (₹)</label>
                        <input type="number" step="0.01" min="0" name="tax_amount"
                               x-model.number="taxAmount"
                               @input="recalculateFromTotals()"
                               class="w-28 px-2 py-1 text-xs font-bold border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-0.5">Total Amount (₹)</label>
                        <input type="number" step="0.01" min="0" name="edited_total_amount"
                               x-model="totalAmountInput"
                               @input="totalManuallyEdited = true; syncPaidDefault()"
                               class="w-32 px-2 py-1 text-sm font-black border border-neutral-900 bg-white focus:outline-none">
                    </div>
                </div>

                <button type="submit"
                        :disabled="submitting"
                        class="px-5 py-2.5 bg-neutral-900 hover:bg-black disabled:opacity-50 text-white text-xs font-bold uppercase tracking-wider transition-colors shrink-0 cursor-pointer">
                    <span x-text="submitting ? 'Saving...' : 'Save Purchase Record'"></span>
                </button>
            </div>
        </div>
    </form>

    <!-- BARCODE / QR SCANNER MODAL -->
    <div x-show="scannerModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
        <div class="bg-white border border-neutral-300 w-full max-w-md p-5 space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-200 pb-2.5">
                <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Scan Product Barcode / QR</h3>
                <button type="button" @click="closeScannerModal()" class="text-neutral-500 hover:text-neutral-900 text-lg leading-none cursor-pointer">&times;</button>
            </div>

            <div class="space-y-3">
                <div class="relative bg-neutral-900 aspect-video overflow-hidden flex items-center justify-center">
                    <video x-ref="scannerVideo" class="w-full h-full object-cover" autoplay playsinline muted></video>
                    <div x-show="scannerStatus" class="absolute bottom-2 left-2 right-2 px-2.5 py-1 bg-black/75 text-white text-[11px] text-center" x-text="scannerStatus"></div>
                </div>

                <div class="flex gap-2">
                    <input type="text"
                           x-model="manualScanCode"
                           @keydown.enter.prevent="resolveBarcode(manualScanCode)"
                           placeholder="Or enter / USB-scan barcode here..."
                           class="flex-1 px-3 py-2 text-xs border border-neutral-300 focus:outline-none focus:border-neutral-900">
                    <button type="button"
                            @click="resolveBarcode(manualScanCode)"
                            class="px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                        Lookup
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- QUICK PRODUCT CREATION MODAL -->
    <div x-show="quickModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
        <div class="bg-white border border-neutral-300 w-full max-w-md p-5 space-y-4">
            <div class="flex items-center justify-between border-b border-neutral-200 pb-2.5">
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-900">Quick Product Creation</h3>
                    <p class="text-[11px] text-neutral-500 mt-0.5">Creates product with 0 stock; purchase entry adds stock.</p>
                </div>
                <button type="button" @click="quickModalOpen = false" class="text-neutral-500 hover:text-neutral-900 text-lg leading-none cursor-pointer">&times;</button>
            </div>

            <div x-show="quickError" class="p-2.5 bg-rose-50 border border-rose-300 text-rose-800 text-xs font-semibold" x-text="quickError"></div>

            <div class="space-y-3">
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Product Name *</label>
                    <input type="text" x-model="quickForm.name" required
                           placeholder="e.g. Kanchipuram Silk Saree"
                           class="w-full px-3 py-2 text-xs border border-neutral-300 focus:outline-none focus:border-neutral-900">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Category</label>
                        <select x-model="quickForm.category_id"
                                class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            <option value="">Uncategorized</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Barcode (Auto if blank)</label>
                        <input type="text" x-model="quickForm.barcode"
                               placeholder="Auto from Product ID"
                               class="w-full px-3 py-2 text-xs border border-neutral-300 focus:outline-none focus:border-neutral-900">
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2.5">
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Cost / Original Price (₹)</label>
                        <input type="number" step="0.01" min="0" x-model="quickForm.cost_price"
                               placeholder="Optional"
                               class="w-full px-3 py-2 text-xs border border-neutral-300 focus:outline-none focus:border-neutral-900">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-500 mb-1">Selling Price (₹)</label>
                        <input type="number" step="1" min="0" x-model="quickForm.numeric_price"
                               placeholder="Optional"
                               class="w-full px-3 py-2 text-xs border border-neutral-300 focus:outline-none focus:border-neutral-900">
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-2 border-t border-neutral-200">
                    <button type="button" @click="quickModalOpen = false"
                            class="px-4 py-2 border border-neutral-300 text-xs font-semibold text-neutral-700 hover:bg-neutral-100 cursor-pointer">
                        Cancel
                    </button>
                    <button type="button"
                            @click="submitQuickProduct()"
                            :disabled="quickSaving"
                            class="px-4 py-2 bg-neutral-900 hover:bg-black disabled:opacity-50 text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                        <span x-text="quickSaving ? 'Creating...' : 'Save & Add to Purchase'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function purchaseEntryForm() {
    const initialProducts = @json($products);
    const savedVendors = @json($vendors);

    return {
        products: initialProducts,
        vendors: savedVendors,
        items: [],
        searchQuery: '',
        searchOpen: false,
        searchHighlightedIndex: 0,
        searchTimer: null,
        searchAbort: null,

        selectedVendorId: '',
        vendor: {
            name: @json(old('supplier_name', '')),
            phone: @json(old('supplier_phone', '')),
            email: @json(old('supplier_email', '')),
            gstin: @json(old('vendor_gstin', '')),
        },

        discountAmount: Number(@json((float) old('discount_amount', 0))),
        taxAmount: Number(@json((float) old('tax_amount', 0))),
        totalAmountInput: '0.00',
        totalManuallyEdited: false,

        isSplitPayment: false,
        paymentMethod: 'Cash',
        totalPaidInput: '0.00',
        totalPaidManuallyEdited: false,
        splitPayments: [
            { uid: 1, method: 'Cash', amount: '' },
            { uid: 2, method: 'UPI', amount: '' },
        ],

        submitting: false,
        formError: '',

        // Barcode scanner state
        scannerModalOpen: false,
        scannerStatus: '',
        manualScanCode: '',
        mediaStream: null,
        scanRafId: null,

        // Quick product creation state
        quickModalOpen: false,
        quickSaving: false,
        quickError: '',
        quickForm: {
            name: '',
            category_id: '',
            cost_price: '',
            numeric_price: '',
            original_price: '',
            barcode: '',
        },

        onPurchaseSearchInput() {
            this.searchOpen = true;
            this.searchHighlightedIndex = 0;
            clearTimeout(this.searchTimer);
            const q = (this.searchQuery || '').trim();
            if (q.length < 2) return;
            this.searchTimer = setTimeout(async () => {
                if (this.searchAbort) this.searchAbort.abort();
                this.searchAbort = new AbortController();
                try {
                    const res = await fetch(`{{ route('admin.products.lookup') }}?q=${encodeURIComponent(q)}&limit=20`, {
                        headers: { 'Accept': 'application/json' },
                        signal: this.searchAbort.signal,
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    if (data && Array.isArray(data.products)) {
                        data.products.forEach((remote) => {
                            const idx = this.products.findIndex((p) => Number(p.id) === Number(remote.id));
                            if (idx === -1) {
                                this.products.push(remote);
                            } else {
                                this.products[idx] = { ...this.products[idx], ...remote };
                            }
                        });
                    }
                } catch (e) {
                    // Ignore aborted requests
                }
            }, 180);
        },

        movePurchaseHighlight(delta) {
            const len = this.filteredSearchProducts.length;
            if (!len) return;
            this.searchOpen = true;
            this.searchHighlightedIndex = (this.searchHighlightedIndex + delta + len) % len;
        },

        get filteredSearchProducts() {
            const q = (this.searchQuery || '').trim().toLowerCase();
            if (!q) return [];
            return this.products.filter(p =>
                (p.name || '').toLowerCase().includes(q) ||
                (p.sku || '').toLowerCase().includes(q) ||
                (p.barcode || '').toLowerCase().includes(q) ||
                (p.hsn_code || '').toLowerCase().includes(q) ||
                String(p.id) === q
            ).slice(0, 20);
        },

        handleSearchEnter() {
            const q = (this.searchQuery || '').trim();
            if (!q) return;
            if (this.resolveBarcode(q, false)) {
                return;
            }
            const matches = this.filteredSearchProducts;
            if (matches.length > 0) {
                const chosen = matches[this.searchHighlightedIndex] || matches[0];
                this.addProductToPurchase(chosen);
            }
        },

        addProductToPurchase(prod) {
            const existing = this.items.find(i => Number(i.product_id) === Number(prod.id));
            if (existing) {
                existing.quantity = Number(existing.quantity || 0) + 1;
            } else {
                this.items.push({
                    product_id: prod.id,
                    name: prod.name,
                    sku: prod.sku || '',
                    barcode: prod.barcode || '',
                    stock_quantity: prod.stock_quantity ?? 0,
                    quantity: 1,
                    unit_cost: Number(prod.cost_price ?? 0),
                });
            }
            this.searchQuery = '';
            this.searchOpen = false;
            this.recalculateFromItems();
        },

        removeItem(index) {
            this.items.splice(index, 1);
            this.recalculateFromItems();
        },

        lineTotal(item) {
            return Math.max(0, Number(item.quantity || 0) * Number(item.unit_cost || 0));
        },

        subtotal() {
            return this.items.reduce((sum, item) => sum + this.lineTotal(item), 0);
        },

        taxableAmount() {
            const disc = Math.min(this.subtotal(), Math.max(0, Number(this.discountAmount || 0)));
            return Math.max(0, this.subtotal() - disc);
        },

        calculatedTotal() {
            return Math.max(0, this.taxableAmount() + Math.max(0, Number(this.taxAmount || 0)));
        },

        finalTotal() {
            const val = parseFloat(this.totalAmountInput);
            return Number.isFinite(val) ? Math.max(0, val) : this.calculatedTotal();
        },

        recalculateFromItems() {
            this.totalManuallyEdited = false;
            this.totalAmountInput = this.calculatedTotal().toFixed(2);
            this.syncPaidDefault();
        },

        recalculateFromTotals() {
            this.totalManuallyEdited = false;
            this.totalAmountInput = this.calculatedTotal().toFixed(2);
            this.syncPaidDefault();
        },

        syncPaidDefault() {
            if (!this.totalPaidManuallyEdited && !this.isSplitPayment) {
                this.totalPaidInput = this.finalTotal().toFixed(2);
            }
        },

        onSplitToggle() {
            if (!this.isSplitPayment) {
                this.syncPaidDefault();
            }
        },

        effectivePaid() {
            if (this.isSplitPayment) {
                return this.splitPayments.reduce((sum, s) => sum + Math.max(0, Number(s.amount || 0)), 0);
            }
            const val = parseFloat(this.totalPaidInput);
            return Number.isFinite(val) ? Math.max(0, val) : 0;
        },

        balanceDue() {
            return Math.max(0, this.finalTotal() - this.effectivePaid());
        },

        applyVendor() {
            const found = this.vendors.find(v => String(v.id) === String(this.selectedVendorId));
            if (found) {
                this.vendor.name = found.name || '';
                this.vendor.phone = found.phone || '';
                this.vendor.email = found.email || '';
                this.vendor.gstin = found.gstin || '';
            }
        },

        resolveBarcode(rawCode, openPromptOnMiss = true) {
            const code = (rawCode || '').trim();
            if (!code) return false;

            const normalized = code.toLowerCase();
            const match = this.products.find(p =>
                (p.barcode || '').toLowerCase() === normalized ||
                (p.sku || '').toLowerCase() === normalized ||
                String(p.id) === code
            );

            if (match) {
                this.addProductToPurchase(match);
                this.closeScannerModal();
                return true;
            }

            if (openPromptOnMiss) {
                this.closeScannerModal();
                this.openQuickCreateModal('', code);
            }
            return false;
        },

        async openScannerModal() {
            this.scannerModalOpen = true;
            this.manualScanCode = '';
            this.scannerStatus = 'Starting camera...';

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.scannerStatus = 'Camera unavailable. Enter or USB-scan barcode below.';
                return;
            }

            try {
                this.mediaStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment' }
                });
                const video = this.$refs.scannerVideo;
                if (video) {
                    video.srcObject = this.mediaStream;
                }

                if ('BarcodeDetector' in window) {
                    this.scannerStatus = 'Point camera at barcode or QR code...';
                    const detector = new window.BarcodeDetector({
                        formats: ['ean_13', 'ean_8', 'code_128', 'code_39', 'qr_code', 'upc_a', 'upc_e']
                    });
                    const scanLoop = async () => {
                        if (!this.scannerModalOpen) return;
                        try {
                            if (video && video.readyState >= 2) {
                                const codes = await detector.detect(video);
                                if (codes.length > 0 && codes[0].rawValue) {
                                    this.resolveBarcode(codes[0].rawValue, true);
                                    return;
                                }
                            }
                        } catch (e) {}
                        this.scanRafId = requestAnimationFrame(scanLoop);
                    };
                    this.scanRafId = requestAnimationFrame(scanLoop);
                } else {
                    this.scannerStatus = 'Live barcode detector unsupported in this browser. Use USB scanner or enter code below.';
                }
            } catch (err) {
                this.scannerStatus = 'Camera permission denied. Enter or USB-scan barcode below.';
            }
        },

        closeScannerModal() {
            this.scannerModalOpen = false;
            if (this.scanRafId) {
                cancelAnimationFrame(this.scanRafId);
                this.scanRafId = null;
            }
            if (this.mediaStream) {
                this.mediaStream.getTracks().forEach(t => t.stop());
                this.mediaStream = null;
            }
        },

        openQuickCreateModal(prefillName = '', prefillBarcode = '') {
            this.searchOpen = false;
            this.quickError = '';
            this.quickForm = {
                name: prefillName,
                category_id: '',
                cost_price: '',
                numeric_price: '',
                original_price: '',
                barcode: prefillBarcode,
            };
            this.quickModalOpen = true;
        },

        async submitQuickProduct() {
            this.quickError = '';
            if (!this.quickForm.name.trim()) {
                this.quickError = 'Product Name is required.';
                return;
            }

            const payload = {
                name: this.quickForm.name.trim(),
                category_id: this.quickForm.category_id || null,
                cost_price: this.quickForm.cost_price !== '' ? this.quickForm.cost_price : null,
                numeric_price: this.quickForm.numeric_price !== '' ? this.quickForm.numeric_price : null,
                barcode: this.quickForm.barcode.trim() || null,
            };

            this.quickSaving = true;
            try {
                const res = await fetch(@json(route('admin.purchases.quick-product')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token()),
                    },
                    body: JSON.stringify(payload),
                });

                const data = await res.json();
                if (!res.ok) {
                    const firstErr = data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Failed to create product.');
                    this.quickError = firstErr;
                    return;
                }

                this.products.unshift(data.product);
                this.addProductToPurchase(data.product);
                this.quickModalOpen = false;
            } catch (e) {
                this.quickError = 'Network error while creating product.';
            } finally {
                this.quickSaving = false;
            }
        },

        handleFormSubmit(event) {
            this.formError = '';
            if (this.items.length === 0) {
                event.preventDefault();
                this.formError = 'Please add at least one product to the purchase.';
                return;
            }
            if (this.effectivePaid() > this.finalTotal() + 0.01) {
                event.preventDefault();
                this.formError = 'Total Paid cannot exceed Total Purchase Amount.';
                return;
            }
            if (this.isSplitPayment && this.effectivePaid() <= 0) {
                event.preventDefault();
                this.formError = 'Enter at least one split payment amount.';
                return;
            }
            this.submitting = true;
        },
    };
}
</script>
@endsection
