@extends('admin.layouts.app')

@section('title', 'Shipping Configuration')
@section('header_title', 'Shipping Configuration')

@section('content')
<div class="max-w-4xl mx-auto space-y-6"
     x-data="{
        originPin: '{{ old('shipping_origin_pincode', $settings['origin_pincode'] ?? '400002') }}',
        originCity: '{{ old('shipping_origin_city', $settings['origin_city'] ?? 'Mumbai') }}',
        originState: '{{ old('shipping_origin_state', $settings['origin_state'] ?? 'Maharashtra') }}',
        freeKm: {{ (float) old('shipping_free_distance_km', $settings['free_distance_km'] ?? 5) }},
        ratePerKm: {{ (float) old('shipping_charge_per_km', $settings['charge_per_km'] ?? 10) }},
        kmEnabled: {{ old('shipping_km_enabled', ($settings['km_enabled'] ?? true) ? '1' : '0') === '1' ? 'true' : 'false' }},
        pinLoading: false,
        pinMessage: '',
        pinError: '',
        lookupOriginPin() {
            const clean = String(this.originPin || '').replace(/\D/g, '').slice(0, 6);
            this.originPin = clean;
            this.pinMessage = '';
            this.pinError = '';
            if (clean.length !== 6) {
                return;
            }
            this.pinLoading = true;
            fetch('{{ route('checkout.pincode-lookup') }}?pincode=' + encodeURIComponent(clean), {
                headers: { 'Accept': 'application/json' }
            })
            .then(r => r.json().then(data => ({ ok: r.ok, data })))
            .then(({ ok, data }) => {
                this.pinLoading = false;
                if (ok && data.valid) {
                    if (data.city) this.originCity = data.city;
                    if (data.state) this.originState = data.state;
                    this.pinMessage = [data.post_office, data.district, data.state].filter(Boolean).join(', ');
                } else {
                    this.pinError = data.message || 'PIN code could not be verified.';
                }
            })
            .catch(() => {
                this.pinLoading = false;
                this.pinError = 'Unable to verify PIN code right now.';
            });
        }
     }">

    <form action="{{ route('admin.settings.shipping.update') }}" method="POST" class="space-y-6">
        @csrf

        <!-- 1. Business / Pickup Location -->
        <div class="bg-white rounded-none border border-neutral-200 p-6 sm:p-7">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 mb-6 border-b border-neutral-200">
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-900">
                        Business / Pickup Location
                    </h3>
                    <p class="text-[11px] text-neutral-500 mt-0.5">
                        Starting dispatch location used as the origin for calculating customer delivery distances.
                    </p>
                </div>
                @if(!empty($settings['origin_lat']) && !empty($settings['origin_lng']))
                    <span class="px-2.5 py-1 text-[10px] font-mono font-bold uppercase tracking-wider border bg-emerald-50 text-emerald-900 border-emerald-300 shrink-0">
                        Origin Locked: {{ number_format((float) $settings['origin_lat'], 4) }}, {{ number_format((float) $settings['origin_lng'], 4) }}
                    </span>
                @endif
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                        Business PIN Code <span class="text-rose-600">*</span>
                    </label>
                    <div class="relative">
                        <input type="text"
                               name="shipping_origin_pincode"
                               x-model="originPin"
                               @input.debounce.350ms="lookupOriginPin()"
                               maxlength="6"
                               inputmode="numeric"
                               required
                               placeholder="400002"
                               class="w-full px-3 py-2 rounded-none border border-neutral-300 font-mono text-xs bg-white focus:outline-none focus:border-neutral-900">
                        <span x-show="pinLoading" x-cloak class="absolute right-2.5 top-2 text-[10px] font-semibold text-neutral-500">Checking...</span>
                    </div>
                    <p x-show="pinMessage" x-cloak x-text="pinMessage" class="text-[10px] text-emerald-700 font-semibold mt-1"></p>
                    <p x-show="pinError" x-cloak x-text="pinError" class="text-[10px] text-rose-600 font-semibold mt-1"></p>
                    <p x-show="!pinMessage && !pinError" class="text-[10px] text-neutral-500 mt-1">6-digit Indian PIN code of dispatch hub.</p>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                        City <span class="text-rose-600">*</span>
                    </label>
                    <input type="text"
                           name="shipping_origin_city"
                           x-model="originCity"
                           required
                           placeholder="Mumbai"
                           class="w-full px-3 py-2 rounded-none border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                        State <span class="text-rose-600">*</span>
                    </label>
                    <select name="shipping_origin_state"
                            x-model="originState"
                            required
                            class="w-full px-3 py-2 rounded-none border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
                        @foreach($states as $stateName => $stateCode)
                            <option value="{{ $stateName }}" {{ old('shipping_origin_state', $settings['origin_state'] ?? 'Maharashtra') === $stateName ? 'selected' : '' }}>
                                {{ $stateName }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                        Business Pickup Address <span class="text-rose-600">*</span>
                    </label>
                    <textarea name="shipping_origin_address"
                              rows="2"
                              required
                              placeholder="42, Textile Market Road, Kalbadevi"
                              class="w-full px-3 py-2 rounded-none border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">{{ old('shipping_origin_address', $settings['origin_address'] ?? '') }}</textarea>
                    <p class="text-[10px] text-neutral-500 mt-1">Used for address-level geocoding and distance calculation.</p>
                </div>
            </div>
        </div>

        <!-- 2. Distance & Per-KM Rate Configuration -->
        <div class="bg-white rounded-none border border-neutral-200 p-6 sm:p-7">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 mb-6 border-b border-neutral-200">
                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-900">
                        Distance Limits &amp; Shipping Rates (Domestic)
                    </h3>
                    <p class="text-[11px] text-neutral-500 mt-0.5">
                        Configure the free delivery radius and per-kilometer fee charged beyond that distance.
                    </p>
                </div>
                <label class="inline-flex items-center gap-2.5 px-3 py-2 border border-neutral-300 bg-neutral-50 cursor-pointer shrink-0">
                    <input type="checkbox"
                           name="shipping_km_enabled"
                           value="1"
                           x-model="kmEnabled"
                           class="rounded-none text-neutral-900 focus:ring-neutral-900 border-neutral-300">
                    <span class="text-xs font-bold uppercase tracking-wider text-neutral-900"
                          x-text="kmEnabled ? 'KM Charge Enabled' : 'KM Charge Disabled'"></span>
                </label>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                        Free Delivery Distance (KM) <span class="text-rose-600">*</span>
                    </label>
                    <input type="number"
                           step="0.1"
                           min="0"
                           name="shipping_free_distance_km"
                           x-model.number="freeKm"
                           required
                           class="w-full px-3 py-2 rounded-none border border-neutral-300 text-xs font-bold bg-white focus:outline-none focus:border-neutral-900">
                    <p class="text-[10px] text-neutral-500 mt-1">Deliveries within this distance from the pickup location are free (₹0).</p>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                        Shipping Charge Per KM (₹) <span class="text-rose-600">*</span>
                    </label>
                    <input type="number"
                           step="0.5"
                           min="0"
                           name="shipping_charge_per_km"
                           x-model.number="ratePerKm"
                           required
                           class="w-full px-3 py-2 rounded-none border border-neutral-300 text-xs font-bold bg-white focus:outline-none focus:border-neutral-900">
                    <p class="text-[10px] text-neutral-500 mt-1">Rate charged per kilometer beyond the free delivery distance.</p>
                </div>
            </div>

            <!-- Live Calculation Preview -->
            <div class="mt-6 p-4 bg-neutral-50 border border-neutral-200 text-xs space-y-1.5">
                <p class="text-[10px] font-bold uppercase tracking-wider text-neutral-500">Live Example Calculation (12 KM Delivery)</p>
                <div class="flex flex-wrap items-center justify-between gap-2 text-neutral-700">
                    <span>
                        Free up to <strong class="text-neutral-900" x-text="(Number(freeKm) || 0) + ' KM'"></strong>
                        &bull; Billable extra distance:
                        <strong class="text-neutral-900" x-text="Math.max(0, 12 - (Number(freeKm) || 0)).toFixed(2) + ' KM'"></strong>
                        &times; ₹<span x-text="(Number(ratePerKm) || 0).toFixed(2)"></span>/KM
                    </span>
                    <span class="font-bold text-neutral-900 text-sm">
                        Shipping: ₹<span x-text="(Math.max(0, 12 - (Number(freeKm) || 0)) * (Number(ratePerKm) || 0)).toFixed(2)"></span>
                    </span>
                </div>
            </div>
        </div>

        <!-- Submit Button -->
        <div class="flex items-center justify-end">
            <button type="submit"
                    class="px-6 py-2.5 rounded-none bg-neutral-900 hover:bg-neutral-800 text-white text-xs font-bold uppercase tracking-wider transition-all border border-neutral-900 cursor-pointer">
                Save Shipping Configuration
            </button>
        </div>
    </form>

    <!-- 3. International Country-Wise Shipping Rates -->
    <div class="bg-white rounded-none border border-neutral-200 p-6 sm:p-7 space-y-6"
         x-data="{
            countries: @js(collect($availableCountries ?? [])->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values()->all()),
            search: '',
            dropdownOpen: false,
            selectedCode: '',
            selectedName: '',
            get filteredCountries() {
                const q = this.search.trim().toLowerCase();
                if (!q) return this.countries.slice(0, 60);
                return this.countries.filter(c => c.name.toLowerCase().includes(q) || c.code.toLowerCase().includes(q));
            },
            pickCountry(c) {
                this.selectedCode = c.code;
                this.selectedName = c.name;
                this.search = c.name + ' (' + c.code + ')';
                this.dropdownOpen = false;
            }
         }">
        <div class="pb-4 border-b border-neutral-200">
            <h3 class="text-xs font-bold uppercase tracking-wider text-neutral-900">
                International Country-Wise Shipping Rates
            </h3>
            <p class="text-[11px] text-neutral-500 mt-0.5">
                Configure flat shipping rates per destination country. Customers outside India can only place orders for countries listed as active below.
            </p>
        </div>

        <form action="{{ route('admin.settings.shipping.international.store') }}" method="POST"
              class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-end">
            @csrf
            <div class="sm:col-span-6 relative">
                <label class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Search &amp; Select Country <span class="text-rose-600">*</span>
                </label>
                <input type="hidden" name="country_code" :value="selectedCode" required>
                <input type="text"
                       x-model="search"
                       @focus="dropdownOpen = true"
                       @input="dropdownOpen = true; selectedCode = ''"
                       @click.away="dropdownOpen = false"
                       placeholder="Type country name (e.g. United Arab Emirates, UK)..."
                       autocomplete="off"
                       class="w-full px-3 py-2 rounded-none border border-neutral-300 text-xs bg-white focus:outline-none focus:border-neutral-900">
                <div x-show="dropdownOpen" x-cloak
                     class="absolute z-30 left-0 right-0 mt-1 max-h-56 overflow-y-auto bg-white border border-neutral-300 shadow-lg">
                    <template x-for="c in filteredCountries" :key="c.code">
                        <button type="button"
                                @click="pickCountry(c)"
                                class="w-full text-left px-3 py-2 text-xs hover:bg-neutral-100 flex items-center justify-between border-b border-neutral-100 cursor-pointer">
                            <span x-text="c.name" class="font-medium text-neutral-800"></span>
                            <span x-text="c.code" class="font-mono text-[10px] text-neutral-500"></span>
                        </button>
                    </template>
                    <div x-show="filteredCountries.length === 0" class="px-3 py-2 text-xs text-neutral-400">
                        No matching unconfigured countries found.
                    </div>
                </div>
            </div>

            <div class="sm:col-span-3">
                <label class="block text-[11px] font-bold text-neutral-700 uppercase tracking-wider mb-1.5">
                    Shipping Rate (₹) <span class="text-rose-600">*</span>
                </label>
                <input type="number" name="shipping_rate" step="0.01" min="0" required placeholder="800"
                       class="w-full px-3 py-2 rounded-none border border-neutral-300 text-xs font-bold bg-white focus:outline-none focus:border-neutral-900">
            </div>

            <div class="sm:col-span-3">
                <button type="submit"
                        :disabled="!selectedCode"
                        class="w-full px-4 py-2 rounded-none bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider disabled:opacity-40 cursor-pointer">
                    + Add Country Rate
                </button>
            </div>
        </form>

        <div class="overflow-x-auto border border-neutral-200">
            <table class="w-full text-left text-xs">
                <thead class="bg-neutral-50 border-b border-neutral-200 text-[10px] font-bold uppercase tracking-wider text-neutral-600">
                    <tr>
                        <th class="px-4 py-3">Country</th>
                        <th class="px-4 py-3">Code</th>
                        <th class="px-4 py-3">Shipping Rate (₹)</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-neutral-200">
                    @forelse($internationalRates ?? [] as $rate)
                        <tr>
                            <td class="px-4 py-3 font-semibold text-neutral-900">{{ $rate->country_name }}</td>
                            <td class="px-4 py-3 font-mono text-neutral-500">{{ $rate->country_code }}</td>
                            <td class="px-4 py-3">
                                <form action="{{ route('admin.settings.shipping.international.update', $rate) }}" method="POST"
                                      class="flex items-center gap-2">
                                    @csrf
                                    @method('PUT')
                                    <input type="number" name="shipping_rate" value="{{ $rate->shipping_rate }}" step="0.01" min="0"
                                           class="w-28 px-2 py-1 border border-neutral-300 text-xs font-bold bg-white">
                                    <label class="inline-flex items-center gap-1 text-[11px] text-neutral-700">
                                        <input type="checkbox" name="is_active" value="1" {{ $rate->is_active ? 'checked' : '' }}>
                                        <span>Active</span>
                                    </label>
                                    <button type="submit"
                                            class="px-2.5 py-1 bg-neutral-900 text-white text-[10px] font-bold uppercase tracking-wider cursor-pointer">
                                        Save
                                    </button>
                                </form>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase border {{ $rate->is_active ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-neutral-100 text-neutral-600 border-neutral-300' }}">
                                    {{ $rate->is_active ? 'Active' : 'Disabled' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <form action="{{ route('admin.settings.shipping.international.destroy', $rate) }}" method="POST"
                                      onsubmit="return confirm('Remove shipping rate for {{ $rate->country_name }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="px-2.5 py-1 border border-rose-200 bg-rose-50 text-rose-700 text-[10px] font-bold uppercase tracking-wider cursor-pointer">
                                        Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-neutral-400">
                                No international country shipping rates configured yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
