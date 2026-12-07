@extends('admin.layouts.app')

@section('title', $purchase ? 'Edit Purchase Entry' : 'New Purchase Entry')
@section('header_title', $purchase ? 'Edit Purchase Entry #' . $purchase->reference_number : 'New Purchase Entry')

@section('header_actions')
    <a href="{{ route('admin.purchases.index') }}"
       class="px-3.5 py-2 border border-neutral-300 text-neutral-800 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider bg-white">
        Back to Purchase History
    </a>
@endsection

@section('content')
@php
    $initialItems = old('items');
    if (! is_array($initialItems)) {
        if ($purchase && $purchase->items->count() > 0) {
            $initialItems = $purchase->items->map(fn ($item) => [
                'product_id' => (string) $item->product_id,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
            ])->values()->all();
        } else {
            $initialItems = [
                ['product_id' => '', 'quantity' => 1, 'unit_price' => 0],
            ];
        }
    }
    $productsMap = $products->mapWithKeys(fn ($p) => [
        $p->id => [
            'name' => $p->name,
            'sku' => $p->sku ?: 'SKU-' . $p->id,
            'stock' => (int) $p->stock_quantity,
            'cost' => (float) $p->cost_price,
        ],
    ]);
@endphp

<form method="POST"
      action="{{ $purchase ? route('admin.purchases.update', $purchase) : route('admin.purchases.store') }}"
      x-data="{
          products: @js($productsMap),
          items: @js($initialItems),
          additionalExpenses: {{ (float) old('additional_expenses', $purchase?->additional_expenses ?? 0) }},
          addItem() {
              this.items.push({ product_id: '', quantity: 1, unit_price: 0 });
          },
          removeItem(idx) {
              if (this.items.length > 1) {
                  this.items.splice(idx, 1);
              }
          },
          onProductChange(item) {
              if (item.product_id && this.products[item.product_id]) {
                  const defaultCost = this.products[item.product_id].cost;
                  if (Number(item.unit_price) === 0 && defaultCost > 0) {
                      item.unit_price = defaultCost;
                  }
              }
          },
          lineTotal(item) {
              return (Math.max(0, Number(item.quantity || 0)) * Math.max(0, Number(item.unit_price || 0)));
          },
          subtotal() {
              return this.items.reduce((sum, item) => sum + this.lineTotal(item), 0);
          },
          totalAmount() {
              return this.subtotal() + Math.max(0, Number(this.additionalExpenses || 0));
          },
          totalQty() {
              return this.items.reduce((sum, item) => sum + Math.max(0, parseInt(item.quantity || 0, 10)), 0);
          },
          formatMoney(val) {
              return Number(val || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          }
      }"
      class="space-y-6">
    @csrf
    @if($purchase)
        @method('PUT')
    @endif

    <!-- Purchase Metadata -->
    <div class="bg-white border border-neutral-200 p-5">
        <h2 class="text-xs font-bold uppercase tracking-widest text-neutral-900 mb-4 pb-2 border-b border-neutral-200">
            Purchase Details
        </h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Reference Number *</label>
                <input type="text"
                       name="reference_number"
                       value="{{ old('reference_number', $suggestedReference) }}"
                       {{ $purchase ? 'readonly' : 'required' }}
                       class="w-full px-3 py-2 text-xs font-mono border border-neutral-300 {{ $purchase ? 'bg-neutral-100 text-neutral-600' : 'bg-white' }}">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Purchase Date *</label>
                <input type="date"
                       name="purchase_date"
                       value="{{ old('purchase_date', $defaultDate) }}"
                       required
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Supplier Name</label>
                <input type="text"
                       name="supplier_name"
                       value="{{ old('supplier_name', $purchase?->supplier_name) }}"
                       placeholder="e.g. Kanchipuram Weavers Guild"
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Payment Method *</label>
                <select name="payment_method" required class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    @foreach(['Cash', 'UPI', 'Bank Transfer', 'Card', 'Credit / Payable'] as $method)
                        <option value="{{ $method }}" {{ old('payment_method', $purchase?->payment_method ?? 'Cash') === $method ? 'selected' : '' }}>
                            {{ $method }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <!-- Products Builder -->
    <div class="bg-white border border-neutral-200 p-5">
        <div class="flex items-center justify-between mb-4 pb-2 border-b border-neutral-200">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-widest text-neutral-900">Purchased Products</h2>
                <p class="text-[11px] text-neutral-500 mt-0.5">Add one or more products to this purchase entry. Stock &amp; cost price will update automatically.</p>
            </div>
            <button type="button"
                    @click="addItem()"
                    class="px-3.5 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                + Add Product
            </button>
        </div>

        <div class="space-y-3">
            <template x-for="(item, idx) in items" :key="idx">
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end p-3 bg-neutral-50 border border-neutral-200">
                    <div class="sm:col-span-5">
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Product *</label>
                        <select :name="'items[' + idx + '][product_id]'"
                                x-model="item.product_id"
                                @change="onProductChange(item)"
                                required
                                class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                            <option value="">Select Product...</option>
                            @foreach($products as $prod)
                                <option value="{{ $prod->id }}">
                                    {{ $prod->name }} ({{ $prod->sku ?: 'SKU-'.$prod->id }}) — Stock: {{ $prod->stock_quantity }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Quantity *</label>
                        <input type="number"
                               :name="'items[' + idx + '][quantity]'"
                               x-model="item.quantity"
                               min="1"
                               required
                               class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Unit Price (₹) *</label>
                        <input type="number"
                               step="0.01"
                               min="0"
                               :name="'items[' + idx + '][unit_price]'"
                               x-model="item.unit_price"
                               required
                               class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Line Total</label>
                        <div class="px-3 py-2 text-xs font-bold text-neutral-900 bg-white border border-neutral-200">
                            ₹<span x-text="formatMoney(lineTotal(item))"></span>
                        </div>
                    </div>

                    <div class="sm:col-span-1 flex justify-end">
                        <button type="button"
                                @click="removeItem(idx)"
                                :disabled="items.length === 1"
                                :class="items.length === 1 ? 'opacity-40 cursor-not-allowed' : 'hover:bg-rose-700 hover:text-white cursor-pointer'"
                                class="w-full px-2.5 py-2 border border-rose-300 bg-rose-50 text-rose-700 text-[10px] font-bold uppercase tracking-wider">
                            Remove
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Additional Expenses & Complete Purchase Value Summary -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white border border-neutral-200 p-5 space-y-4">
            <h2 class="text-xs font-bold uppercase tracking-widest text-neutral-900 pb-2 border-b border-neutral-200">
                Additional Purchase Expenses &amp; Notes
            </h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Additional Expenses (₹)</label>
                    <input type="number"
                           step="0.01"
                           min="0"
                           name="additional_expenses"
                           x-model="additionalExpenses"
                           class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                </div>
                <div>
                    <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Expense Description</label>
                    <input type="text"
                           name="additional_expense_notes"
                           value="{{ old('additional_expense_notes', $purchase?->additional_expense_notes) }}"
                           placeholder="e.g. Transport / Freight / Loading"
                           class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">
                </div>
            </div>
            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Purchase Notes</label>
                <textarea name="notes" rows="2" placeholder="Optional supplier invoice # or remarks..."
                          class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white">{{ old('notes', $purchase?->notes) }}</textarea>
            </div>
        </div>

        <div class="bg-white border border-neutral-200 p-5 flex flex-col justify-between">
            <div>
                <h2 class="text-xs font-bold uppercase tracking-widest text-neutral-900 pb-2 border-b border-neutral-200 mb-4">
                    Purchase Value Summary
                </h2>
                <div class="space-y-2.5 text-xs">
                    <div class="flex justify-between text-neutral-600">
                        <span>Total Products / Units:</span>
                        <span class="font-bold text-neutral-900"><span x-text="items.length"></span> line(s) / <span x-text="totalQty()"></span> units</span>
                    </div>
                    <div class="flex justify-between text-neutral-600">
                        <span>Products Subtotal:</span>
                        <span class="font-bold text-neutral-900">₹<span x-text="formatMoney(subtotal())"></span></span>
                    </div>
                    <div class="flex justify-between text-neutral-600">
                        <span>Additional Purchase Expenses:</span>
                        <span class="font-bold text-amber-700">₹<span x-text="formatMoney(additionalExpenses)"></span></span>
                    </div>
                    <div class="pt-3 border-t border-neutral-200 flex justify-between items-center">
                        <span class="text-xs font-bold uppercase tracking-wider text-neutral-900">Complete Purchase Value</span>
                        <span class="text-2xl font-black text-neutral-900">₹<span x-text="formatMoney(totalAmount())"></span></span>
                    </div>
                </div>
            </div>

            <div class="pt-5 flex items-center justify-end gap-3">
                <a href="{{ route('admin.purchases.index') }}"
                   class="px-4 py-2.5 border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-bold uppercase tracking-wider">
                    Cancel
                </a>
                <button type="submit"
                        class="px-6 py-2.5 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    {{ $purchase ? 'Update Purchase & Reconcile' : 'Save Purchase & Update Stock' }}
                </button>
            </div>
        </div>
    </div>
</form>
@endsection
