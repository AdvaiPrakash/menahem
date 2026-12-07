@extends('admin.layouts.app')

@section('title', 'Stock Adjustments & Damage Log')
@section('header_title', 'Stock Adjustments & Damage Log')

@section('header_actions')
    <div class="flex items-center gap-2">
        <a href="{{ route('admin.stock.movements') }}"
           class="px-3 py-1.5 border border-neutral-300 text-neutral-800 text-xs font-bold uppercase tracking-wider hover:bg-neutral-100 bg-white">
            Movement History
        </a>
        <a href="{{ route('admin.stock.index') }}"
           class="px-3 py-1.5 border border-neutral-300 text-neutral-800 text-xs font-bold uppercase tracking-wider hover:bg-neutral-100 bg-white">
            Back to Stock
        </a>
    </div>
@endsection

@section('content')
<div class="space-y-6">
    <!-- Summary KPIs -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Damaged / Lost Units</p>
            <p class="text-xl font-black text-rose-700 mt-1">{{ number_format($lossUnits) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Across damaged, lost &amp; write-off entries</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Total Financial Write-off</p>
            <p class="text-xl font-black text-rose-700 mt-1">₹{{ number_format($lossTotal, 2) }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Reflected as Inventory Loss in Accounts</p>
        </div>
        <div class="bg-white border border-neutral-200 p-4">
            <p class="text-[10px] font-bold uppercase tracking-widest text-neutral-500">Recorded Adjustments</p>
            <p class="text-xl font-black text-neutral-900 mt-1">{{ $adjustments->total() }}</p>
            <p class="text-[11px] text-neutral-500 mt-0.5">Full audit trail</p>
        </div>
    </div>

    @if(auth()->user()->canEditContent())
    <!-- Record Stock Adjustment / Damage / Loss Form -->
    <div class="bg-white border border-neutral-200 p-5" x-data="{
        products: @js($products->mapWithKeys(fn($p) => [$p->id => ['stock' => $p->stock_quantity, 'cost' => (float)$p->cost_price]])),
        productId: '',
        qty: 1,
        unitCost: 0,
        impact: 0,
        syncCost() {
            if (this.productId && this.products[this.productId]) {
                this.unitCost = this.products[this.productId].cost;
                this.recalcImpact();
            }
        },
        recalcImpact() {
            this.impact = (Math.max(0, Number(this.qty || 0)) * Math.max(0, Number(this.unitCost || 0))).toFixed(2);
        }
    }">
        <h2 class="text-xs font-bold uppercase tracking-widest text-neutral-900 mb-4 pb-2 border-b border-neutral-200">
            Record Stock Adjustment / Damaged / Lost Stock
        </h2>

        <form action="{{ route('admin.stock.adjustments.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @csrf
            <div class="lg:col-span-2">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Product *</label>
                <select name="product_id" x-model="productId" @change="syncCost()" required
                        class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                    <option value="">Select Product...</option>
                    @foreach($products as $prod)
                        <option value="{{ $prod->id }}">
                            {{ $prod->name }} ({{ $prod->sku ?: 'SKU-'.$prod->id }}) — Avail: {{ $prod->stock_quantity }} | Cost: ₹{{ number_format((float)$prod->cost_price, 2) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Adjustment Type *</label>
                <select name="adjustment_type" required
                        class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                    <option value="damaged">Damaged Stock (-)</option>
                    <option value="lost">Lost / Missing (-)</option>
                    <option value="write_off">Stock Write-off (-)</option>
                    <option value="manual_reduce">Manual Reduction (-)</option>
                    <option value="manual_add">Manual Addition (+)</option>
                </select>
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Date *</label>
                <input type="date" name="adjustment_date" value="{{ now()->toDateString() }}" required
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Quantity *</label>
                <input type="number" name="quantity" x-model="qty" @input="recalcImpact()" min="1" required
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Unit Cost (₹)</label>
                <input type="number" step="0.01" min="0" name="unit_cost" x-model="unitCost" @input="recalcImpact()"
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Financial Impact (₹)</label>
                <input type="number" step="0.01" min="0" name="financial_impact" x-model="impact"
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div>
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Reason *</label>
                <input type="text" name="reason" required placeholder="e.g. Water damage in transit"
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div class="lg:col-span-3">
                <label class="block text-[10px] font-bold uppercase tracking-wider text-neutral-600 mb-1">Notes (Optional)</label>
                <input type="text" name="notes" placeholder="Additional details for audit trail..."
                       class="w-full px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div class="flex items-end">
                <button type="submit"
                        class="w-full px-4 py-2 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                    Record Adjustment
                </button>
            </div>
        </form>
    </div>
    @endif

    <!-- Adjustment History Table -->
    <div class="bg-white border border-neutral-200 overflow-hidden">
        <div class="p-4 border-b border-neutral-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <h3 class="text-xs font-bold uppercase tracking-widest text-neutral-900">Adjustment History</h3>
            <form method="GET" action="{{ route('admin.stock.adjustments') }}" class="flex flex-wrap gap-2">
                <select name="adjustment_type" class="px-2.5 py-1.5 text-xs border border-neutral-300 bg-white">
                    <option value="">All Types</option>
                    <option value="damaged" {{ $filters['adjustment_type'] === 'damaged' ? 'selected' : '' }}>Damaged</option>
                    <option value="lost" {{ $filters['adjustment_type'] === 'lost' ? 'selected' : '' }}>Lost</option>
                    <option value="write_off" {{ $filters['adjustment_type'] === 'write_off' ? 'selected' : '' }}>Write-off</option>
                    <option value="manual_add" {{ $filters['adjustment_type'] === 'manual_add' ? 'selected' : '' }}>Manual Add</option>
                    <option value="manual_reduce" {{ $filters['adjustment_type'] === 'manual_reduce' ? 'selected' : '' }}>Manual Reduce</option>
                </select>
                <input type="text" name="search" value="{{ $filters['search'] }}" placeholder="Ref #, product, reason..."
                       class="px-2.5 py-1.5 text-xs border border-neutral-300 bg-white">
                <button type="submit" class="px-3 py-1.5 bg-neutral-900 text-white text-xs font-bold uppercase tracking-wider">Filter</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-50 text-[10px] uppercase tracking-wider text-neutral-600 font-bold border-b border-neutral-200">
                    <tr>
                        <th class="py-3 px-4">Date &amp; Ref #</th>
                        <th class="py-3 px-4">Product</th>
                        <th class="py-3 px-4">Type</th>
                        <th class="py-3 px-4 text-center">Qty Change</th>
                        <th class="py-3 px-4 text-right">Unit Cost</th>
                        <th class="py-3 px-4 text-right">Financial Impact</th>
                        <th class="py-3 px-4">Reason</th>
                        <th class="py-3 px-4">By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($adjustments as $adj)
                        <tr class="hover:bg-neutral-50">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="font-mono font-bold text-neutral-900 block">{{ $adj->reference_number }}</span>
                                <span class="text-[10px] text-neutral-500">{{ $adj->adjustment_date?->format('d M Y') }}</span>
                            </td>
                            <td class="py-3 px-4">
                                <span class="font-bold text-neutral-900 block">{{ $adj->product?->name ?? 'Deleted Product' }}</span>
                                <span class="text-[10px] font-mono text-neutral-500">{{ $adj->product?->sku }}</span>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase border {{ $adj->quantity_changed < 0 ? 'bg-rose-50 text-rose-800 border-rose-200' : 'bg-emerald-50 text-emerald-800 border-emerald-200' }}">
                                    {{ $adj->typeLabel() }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center font-bold {{ $adj->quantity_changed < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                                {{ $adj->quantity_changed > 0 ? '+'.$adj->quantity_changed : $adj->quantity_changed }}
                            </td>
                            <td class="py-3 px-4 text-right">₹{{ number_format((float)$adj->unit_cost, 2) }}</td>
                            <td class="py-3 px-4 text-right font-bold {{ $adj->quantity_changed < 0 ? 'text-rose-700' : 'text-neutral-900' }}">
                                ₹{{ number_format((float)$adj->financial_impact, 2) }}
                            </td>
                            <td class="py-3 px-4 text-neutral-700">
                                <span class="block">{{ $adj->reason }}</span>
                                @if($adj->notes)
                                    <span class="text-[10px] text-neutral-400">{{ $adj->notes }}</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-neutral-600">{{ $adj->user?->name ?? 'System' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-8 text-center text-neutral-400">No stock adjustments recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($adjustments->hasPages())
            <div class="p-4 border-t border-neutral-200">{{ $adjustments->links() }}</div>
        @endif
    </div>
</div>
@endsection
