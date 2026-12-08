@extends('admin.layouts.app')

@section('title', $isEdit ? 'Edit Product' : 'Add New Product')
@section('header_title', $isEdit ? 'Edit Product: ' . $product->name : 'Create New Product')

@section('header_actions')
    <a href="{{ route('admin.products.index') }}" 
       class="inline-flex items-center gap-2 px-3 py-2 rounded-none border border-neutral-300 text-neutral-700 hover:bg-neutral-100 text-xs font-semibold uppercase tracking-wider transition-colors">
        ← Back to Products
    </a>
@endsection

@section('content')
<div class="max-w-4xl">
    <form action="{{ $isEdit ? route('admin.products.update', $product) : route('admin.products.store') }}" 
          method="POST" 
          enctype="multipart/form-data" 
          class="space-y-6">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <div class="bg-white p-6 rounded-none border border-neutral-200 shadow-none space-y-6">
            <h2 class="text-sm font-bold uppercase tracking-wider text-neutral-500 border-b border-neutral-200 pb-3">Primary Information</h2>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Product Title / Name *</label>
                    <input type="text" name="name" value="{{ old('name', $product->name) }}" required
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="e.g. 400TC Mulmul Cotton Bedsheet & Dohar Set">
                </div>

                @php
                    $categoriesJson = $categoriesData ?? $categories->map(fn ($c) => [
                        'id' => (int) $c->id,
                        'name' => (string) $c->name,
                        'slug' => (string) $c->slug,
                        'parent_id' => $c->parent_id !== null ? (int) $c->parent_id : null,
                        'path' => $c->path,
                    ])->values()->all();
                    $initialChain = $selectedCategoryChain ?? (old('category_id', $product->category_id) ? [(int) old('category_id', $product->category_id)] : []);
                @endphp
                <div class="md:col-span-2"
                     x-data="{
                        allCategories: @js($categoriesJson),
                        selectedLevels: @js(array_values($initialChain)),
                        init() {
                            if (this.selectedLevels.length === 0) {
                                this.selectedLevels = [''];
                            } else {
                                // Append a trailing empty selector if the deepest selected category has children
                                const lastId = Number(this.selectedLevels[this.selectedLevels.length - 1]);
                                if (this.getChildren(lastId).length > 0) {
                                    this.selectedLevels.push('');
                                }
                            }
                        },
                        getChildren(parentId) {
                            const normalizedParent = parentId === null || parentId === '' ? null : Number(parentId);
                            return this.allCategories.filter(c => (c.parent_id ?? null) === normalizedParent);
                        },
                        optionsForLevel(levelIndex) {
                            if (levelIndex === 0) {
                                return this.getChildren(null);
                            }
                            const parentVal = this.selectedLevels[levelIndex - 1];
                            if (!parentVal) return [];
                            return this.getChildren(Number(parentVal));
                        },
                        levelLabel(levelIndex) {
                            if (levelIndex === 0) return 'Category *';
                            if (levelIndex === 1) return 'Subcategory';
                            return 'Subcategory (Level ' + (levelIndex + 1) + ')';
                        },
                        onLevelChange(levelIndex, value) {
                            this.selectedLevels = this.selectedLevels.slice(0, levelIndex + 1);
                            this.selectedLevels[levelIndex] = value ? Number(value) : '';
                            if (value && this.getChildren(Number(value)).length > 0) {
                                this.selectedLevels.push('');
                            }
                        },
                        get finalCategoryId() {
                            const filled = this.selectedLevels.filter(v => v !== '' && v !== null);
                            return filled.length > 0 ? filled[filled.length - 1] : '';
                        },
                        get breadcrumbText() {
                            const names = this.selectedLevels
                                .filter(v => v !== '' && v !== null)
                                .map(id => this.allCategories.find(c => c.id === Number(id))?.name)
                                .filter(Boolean);
                            return names.join(' \u2192 ');
                        }
                     }">
                    <input type="hidden" name="category_id" :value="finalCategoryId">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        <template x-for="(selectedId, levelIndex) in selectedLevels" :key="levelIndex">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5" x-text="levelLabel(levelIndex)"></label>
                                <select :name="'category_levels[' + levelIndex + ']'"
                                        :value="selectedId"
                                        @change="onLevelChange(levelIndex, $event.target.value)"
                                        class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white">
                                    <option value="" x-text="levelIndex === 0 ? '-- Select Category --' : '-- Select Subcategory --'"></option>
                                    <template x-for="cat in optionsForLevel(levelIndex)" :key="cat.id">
                                        <option :value="cat.id" :selected="Number(selectedId) === cat.id" x-text="cat.name"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                    </div>
                    <p x-show="breadcrumbText" class="text-xs text-neutral-500 mt-2">
                        Selected hierarchy: <span class="font-semibold text-neutral-800" x-text="breadcrumbText"></span>
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Material & Fabric Composition</label>
                    <input type="text" name="material" value="{{ old('material', $product->material) }}"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="e.g. 100% Mulmul Cotton, Belgian Linen">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">SKU (Stock Keeping Unit)</label>
                    <input type="text" name="sku" value="{{ old('sku', $product->sku) }}"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 font-mono text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="e.g. MNH-BED-001 (Auto-generated if empty)">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">HSN Code (GST Invoice)</label>
                    <input type="text" name="hsn_code" value="{{ old('hsn_code', $product->hsn_code ?? '6304') }}"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 font-mono text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="e.g. 6304 or 6302">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">GST Rate (%)</label>
                    <input type="number" step="0.01" name="gst_rate" value="{{ old('gst_rate', $product->gst_rate ?? 5.0) }}"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="12.00">
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-none border border-neutral-200 shadow-none space-y-6">
            <h2 class="text-sm font-bold uppercase tracking-wider text-neutral-500 border-b border-neutral-200 pb-3">Pricing & Inventory</h2>
            
            <div class="grid grid-cols-1 md:grid-cols-5 gap-6">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Selling Price (₹)</label>
                    <input type="number" name="numeric_price" value="{{ old('numeric_price', $product->numeric_price) }}" min="0"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="Optional">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Cost / Original Price (₹)</label>
                    <input type="number" step="0.01" min="0" name="cost_price" value="{{ old('cost_price', $product->cost_price) }}"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="Purchase cost">
                    <input type="hidden" name="original_price" value="{{ old('original_price', $product->original_price) }}">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Barcode</label>
                    <input type="text" name="barcode" value="{{ old('barcode', $product->barcode) }}"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="Optional / Generate later">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Current Stock Qty</label>
                    <input type="number" name="stock_quantity" value="{{ old('stock_quantity', $product->stock_quantity ?? 0) }}" min="0"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm font-semibold focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="0">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Low Stock Alert (&le;)</label>
                    <input type="number" name="low_stock_threshold" value="{{ old('low_stock_threshold', $product->low_stock_threshold ?? 10) }}" min="1"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="10">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Badge / Highlight</label>
                <input type="text" name="badge" value="{{ old('badge', $product->badge) }}"
                       class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                       placeholder="e.g. Bestseller, 30% OFF, New">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 pt-4 border-t border-neutral-200">
                <label class="flex items-center gap-3 p-3 rounded-none border border-neutral-200 hover:bg-neutral-50 cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $product->is_active ?? true) ? 'checked' : '' }} class="rounded-none text-neutral-900 focus:ring-neutral-900 border-neutral-300">
                    <div>
                        <span class="text-sm font-semibold text-neutral-800 block">Active on Storefront</span>
                        <span class="text-xs text-neutral-500">Show to website customers</span>
                    </div>
                </label>

                <label class="flex items-center gap-3 p-3 rounded-none border border-neutral-200 hover:bg-neutral-50 cursor-pointer">
                    <input type="checkbox" name="in_stock" value="1" {{ old('in_stock', $product->in_stock ?? true) ? 'checked' : '' }} class="rounded-none text-neutral-900 focus:ring-neutral-900 border-neutral-300">
                    <div>
                        <span class="text-sm font-semibold text-neutral-800 block">Available in Stock</span>
                        <span class="text-xs text-neutral-500">Visible for immediate purchase</span>
                    </div>
                </label>

                <label class="flex items-center gap-3 p-3 rounded-none border border-neutral-200 hover:bg-neutral-50 cursor-pointer">
                    <input type="checkbox" name="is_bestseller" value="1" {{ old('is_bestseller', $product->is_bestseller) ? 'checked' : '' }} class="rounded-none text-neutral-900 focus:ring-neutral-900 border-neutral-300">
                    <div>
                        <span class="text-sm font-semibold text-neutral-800 block">Mark as Best Seller</span>
                        <span class="text-xs text-neutral-500">Showcases in top picks</span>
                    </div>
                </label>

                <label class="flex items-center gap-3 p-3 rounded-none border border-neutral-200 hover:bg-neutral-50 cursor-pointer">
                    <input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $product->is_featured) ? 'checked' : '' }} class="rounded-none text-neutral-900 focus:ring-neutral-900 border-neutral-300">
                    <div>
                        <span class="text-sm font-semibold text-neutral-800 block">Feature on Homepage</span>
                        <span class="text-xs text-neutral-500">Hero & Trending displays</span>
                    </div>
                </label>
            </div>
        </div>

        @php
            $existingImages = $isEdit ? $product->allImages() : [];
        @endphp
        <div class="bg-white p-6 rounded-none border border-neutral-200 shadow-none space-y-6"
             x-data="{
                maxImages: 5,
                existingCount: {{ count($existingImages) }},
                removedExisting: [],
                hasPrimaryFile: false,
                primaryUrl: @js(old('image', $product->image ?? '')),
                queuedFiles: [],
                uploadError: '',
                get activeExistingCount() {
                    return Math.max(0, this.existingCount - this.removedExisting.length);
                },
                get totalSelectedCount() {
                    const urlOrPrimary = (!{{ $isEdit ? 'true' : 'false' }} && (this.hasPrimaryFile || (this.primaryUrl && this.primaryUrl.trim() !== ''))) ? 1 : ({{ $isEdit ? 'true' : 'false' }} && this.hasPrimaryFile ? 1 : 0);
                    return this.activeExistingCount + urlOrPrimary + this.queuedFiles.length;
                },
                get remainingSlots() {
                    return Math.max(0, this.maxImages - this.totalSelectedCount);
                },
                toggleRemoveExisting(path, checked) {
                    if (checked) {
                        if (!this.removedExisting.includes(path)) this.removedExisting.push(path);
                    } else {
                        this.removedExisting = this.removedExisting.filter(p => p !== path);
                    }
                    this.uploadError = '';
                },
                handlePrimaryFileChange(event) {
                    const file = event.target.files[0];
                    this.uploadError = '';
                    if (!file) {
                        this.hasPrimaryFile = false;
                        return;
                    }
                    if (!this.validateFile(file)) {
                        event.target.value = '';
                        this.hasPrimaryFile = false;
                        return;
                    }
                    this.hasPrimaryFile = true;
                    if (this.totalSelectedCount > this.maxImages) {
                        this.uploadError = 'Maximum 5 images allowed per product. Remove an image to add another.';
                        event.target.value = '';
                        this.hasPrimaryFile = false;
                    }
                },
                handleGallerySelect(event) {
                    const files = Array.from(event.target.files || []);
                    this.uploadError = '';
                    for (const file of files) {
                        if (this.totalSelectedCount >= this.maxImages) {
                            this.uploadError = 'Maximum 5 images allowed per product.';
                            break;
                        }
                        if (!this.validateFile(file)) {
                            continue;
                        }
                        const isDup = this.queuedFiles.some(q => q.file.name === file.name && q.file.size === file.size);
                        if (isDup) {
                            this.uploadError = 'Duplicate image skipped: ' + file.name;
                            continue;
                        }
                        this.queuedFiles.push({
                            id: Date.now() + '_' + Math.random().toString(36).slice(2),
                            file: file,
                            name: file.name,
                            sizeLabel: this.formatSize(file.size),
                            preview: URL.createObjectURL(file)
                        });
                    }
                    event.target.value = '';
                    this.syncInputFiles();
                },
                removeQueuedFile(index) {
                    const item = this.queuedFiles[index];
                    if (item && item.preview) {
                        URL.revokeObjectURL(item.preview);
                    }
                    this.queuedFiles.splice(index, 1);
                    this.uploadError = '';
                    this.syncInputFiles();
                },
                syncInputFiles() {
                    if (!this.$refs.gallerySubmitInput) return;
                    const dt = new DataTransfer();
                    for (const item of this.queuedFiles) {
                        dt.items.add(item.file);
                    }
                    this.$refs.gallerySubmitInput.files = dt.files;
                },
                validateFile(file) {
                    const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
                    if (!allowed.includes(file.type)) {
                        this.uploadError = 'Unsupported file type (' + file.name + '). Allowed: JPG, PNG, WebP, GIF.';
                        return false;
                    }
                    if (file.size > 5 * 1024 * 1024) {
                        this.uploadError = 'File too large (' + file.name + '). Max 5MB per image.';
                        return false;
                    }
                    return true;
                },
                formatSize(bytes) {
                    if (bytes < 1024) return bytes + ' B';
                    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
                    return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
                }
             }">
            <div class="flex items-center justify-between border-b border-neutral-200 pb-3">
                <h2 class="text-sm font-bold uppercase tracking-wider text-neutral-500">Media &amp; Product Gallery</h2>
                <span class="text-xs font-semibold px-2.5 py-1 border border-neutral-200 bg-neutral-50 text-neutral-700"
                      x-text="totalSelectedCount + ' / ' + maxImages + ' Images'"></span>
            </div>

            <div x-show="uploadError" x-cloak class="p-3 border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold" x-text="uploadError"></div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Primary Image Asset URL / Path</label>
                    <input type="text" name="image" x-model="primaryUrl"
                           class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                           placeholder="/images/products/bedsheet-set.webp">
                    <p class="text-xs text-neutral-400 mt-1">Direct public URL or local asset path</p>
                    
                    <div class="mt-4">
                        <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Or Upload New Primary Image</label>
                        <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif"
                               @change="handlePrimaryFileChange($event)"
                               class="w-full text-xs text-neutral-500 file:mr-4 file:py-2 file:px-4 file:rounded-none file:border file:border-neutral-300 file:text-xs file:font-semibold file:bg-neutral-900 file:text-white hover:file:bg-black">
                    </div>

                    <div class="mt-4">
                        <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">
                            Add Gallery Images (Up to 5 Total)
                        </label>
                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" multiple
                               :disabled="remainingSlots === 0"
                               @change="handleGallerySelect($event)"
                               class="w-full text-xs text-neutral-500 file:mr-4 file:py-2 file:px-4 file:rounded-none file:border file:border-neutral-300 file:text-xs file:font-semibold file:bg-neutral-900 file:text-white hover:file:bg-black disabled:opacity-50">
                        <input type="file" name="gallery_files[]" multiple x-ref="gallerySubmitInput" class="hidden">
                        <p class="text-[11px] text-neutral-400 mt-1">
                            Select multiple images together or add them one by one (JPG, PNG, WebP, GIF, max 5MB each, max 5 images).
                        </p>
                    </div>
                </div>

                @if($product->image)
                <div class="p-3 bg-neutral-50 rounded-none border border-neutral-200 text-center">
                    <p class="text-xs font-semibold text-neutral-500 mb-2">Current Primary Image</p>
                    <img src="{{ $product->image }}" alt="Current Image" class="w-32 h-32 object-cover rounded-none mx-auto border border-neutral-300">
                </div>
                @endif
            </div>

            <!-- Live Previews of Newly Queued Images -->
            <div x-show="queuedFiles.length > 0" x-cloak class="pt-4 border-t border-neutral-200 space-y-3">
                <p class="text-xs font-bold uppercase tracking-wider text-neutral-700">
                    Selected Images Ready to Upload (<span x-text="queuedFiles.length"></span>)
                </p>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
                    <template x-for="(item, idx) in queuedFiles" :key="item.id">
                        <div class="p-2 border border-neutral-200 bg-neutral-50 space-y-2 relative">
                            <div class="aspect-square bg-white border border-neutral-200 overflow-hidden flex items-center justify-center">
                                <img :src="item.preview" :alt="item.name" class="w-full h-full object-cover">
                            </div>
                            <div class="text-[10px] text-neutral-600 truncate" x-text="item.name"></div>
                            <div class="flex items-center justify-between text-[10px]">
                                <span class="text-neutral-400" x-text="item.sizeLabel"></span>
                                <button type="button" @click="removeQueuedFile(idx)"
                                        class="text-rose-700 font-bold hover:underline cursor-pointer">
                                    Remove
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            @if(!empty($existingImages))
                <div class="pt-4 border-t border-neutral-200 space-y-3">
                    <p class="text-xs font-bold uppercase tracking-wider text-neutral-700">
                        Manage Uploaded Gallery Images ({{ count($existingImages) }})
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach($existingImages as $idx => $imgPath)
                            <div class="p-3 border border-neutral-200 bg-neutral-50 space-y-2.5">
                                <div class="aspect-[4/3] bg-white border border-neutral-200 overflow-hidden flex items-center justify-center">
                                    <img src="{{ $imgPath }}" alt="Product image {{ $idx + 1 }}" class="w-full h-full object-contain">
                                </div>

                                <div class="flex items-center justify-between text-xs">
                                    <label class="inline-flex items-center gap-1.5 font-semibold text-neutral-800 cursor-pointer">
                                        <input type="radio" name="primary_image" value="{{ $imgPath }}"
                                               {{ ($product->image === $imgPath) ? 'checked' : '' }}
                                               class="text-neutral-900 focus:ring-neutral-900">
                                        <span>Primary</span>
                                    </label>

                                    <label class="inline-flex items-center gap-1.5 text-rose-700 font-semibold cursor-pointer">
                                        <input type="checkbox" name="remove_gallery[]" value="{{ $imgPath }}"
                                               @change="toggleRemoveExisting('{{ $imgPath }}', $event.target.checked)"
                                               class="border-rose-300 text-rose-700">
                                        <span>Remove</span>
                                    </label>
                                </div>

                                <div class="grid grid-cols-2 gap-2 items-center">
                                    <div>
                                        <label class="block text-[10px] font-bold uppercase text-neutral-500">Order</label>
                                        <input type="number" min="0" name="gallery_order[{{ $imgPath }}]" value="{{ $idx }}"
                                               class="w-full px-2 py-1 text-xs border border-neutral-300 bg-white">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold uppercase text-neutral-500">Replace</label>
                                        <input type="file" name="replace_gallery_files[{{ $idx }}]" accept="image/*"
                                               class="w-full text-[10px] text-neutral-500">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div>
                <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Detailed Description</label>
                <textarea name="desc" rows="4" 
                          class="w-full px-4 py-2.5 rounded-none border border-neutral-300 text-sm focus:outline-none focus:border-neutral-900 bg-white"
                          placeholder="Silk and linen blend texture with breathable weave and matching pillow covers...">{{ old('desc', $product->desc) }}</textarea>
            </div>
        </div>

        <!-- Product Highlights, Fabric Details, Wash Care & Shipping -->
        @php
            $initialHighlights = old('highlights', is_array($product->highlights) ? $product->highlights : []);
            $fabricDetails = is_array($product->fabric_details) ? $product->fabric_details : [];
        @endphp
        <div class="bg-white p-6 rounded-none border border-neutral-200 shadow-none space-y-6"
             x-data="{
                highlights: @js(array_values($initialHighlights)),
                addHighlight() { this.highlights.push(''); },
                removeHighlight(i) { this.highlights.splice(i, 1); },
                moveHighlight(i, dir) {
                    const target = i + dir;
                    if (target < 0 || target >= this.highlights.length) return;
                    const copy = [...this.highlights];
                    [copy[i], copy[target]] = [copy[target], copy[i]];
                    this.highlights = copy;
                }
             }">
            <h2 class="text-sm font-bold uppercase tracking-wider text-neutral-500 border-b border-neutral-200 pb-3">
                Product Information &amp; Care (Per Product)
            </h2>

            <!-- Highlights -->
            <div class="space-y-2.5">
                <div class="flex items-center justify-between">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700">Product Highlights</label>
                        <p class="text-[11px] text-neutral-500">Only highlights configured here will display on this product's page.</p>
                    </div>
                    <button type="button" @click="addHighlight()"
                            class="px-3 py-1.5 bg-neutral-900 hover:bg-black text-white text-xs font-bold uppercase tracking-wider cursor-pointer">
                        + Add Highlight
                    </button>
                </div>

                <div class="space-y-2">
                    <template x-for="(hl, index) in highlights" :key="index">
                        <div class="flex items-center gap-2">
                            <input type="text" name="highlights[]" x-model="highlights[index]"
                                   placeholder="e.g. 100% Breathable Weave"
                                   class="flex-1 px-3 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900">
                            <button type="button" @click="moveHighlight(index, -1)" :disabled="index === 0"
                                    class="px-2 py-2 border border-neutral-300 text-xs disabled:opacity-30 cursor-pointer" title="Move up">&uarr;</button>
                            <button type="button" @click="moveHighlight(index, 1)" :disabled="index === highlights.length - 1"
                                    class="px-2 py-2 border border-neutral-300 text-xs disabled:opacity-30 cursor-pointer" title="Move down">&darr;</button>
                            <button type="button" @click="removeHighlight(index)"
                                    class="px-2.5 py-2 border border-rose-200 bg-rose-50 text-rose-700 text-xs font-bold cursor-pointer">&times;</button>
                        </div>
                    </template>
                    <p x-show="highlights.length === 0" class="text-xs text-neutral-400 italic">No highlights configured for this product.</p>
                </div>
            </div>

            <!-- Fabric Details -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t border-neutral-200">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Fabric Details Summary</label>
                    <textarea name="fabric_summary" rows="2"
                              class="w-full px-4 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900"
                              placeholder="Describe fabric texture, weave, and finish...">{{ old('fabric_summary', $fabricDetails['summary'] ?? '') }}</textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Weave Density / Weight</label>
                    <input type="text" name="weave_density" value="{{ old('weave_density', $fabricDetails['weave_density'] ?? '') }}"
                           class="w-full px-4 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900"
                           placeholder="e.g. 400+ Thread Count / 220 GSM">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Craft Origin</label>
                    <input type="text" name="craft_origin" value="{{ old('craft_origin', $fabricDetails['craft_origin'] ?? '') }}"
                           class="w-full px-4 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900"
                           placeholder="e.g. Handcrafted in Karur, India">
                </div>
            </div>

            <!-- Wash & Care -->
            <div class="pt-4 border-t border-neutral-200">
                <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Wash &amp; Care Instructions</label>
                <textarea name="wash_care" rows="3"
                          class="w-full px-4 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900"
                          placeholder="One instruction per line (e.g. Machine wash cold gentle cycle)...">{{ old('wash_care', $product->wash_care) }}</textarea>
            </div>

            <!-- Shipping & Returns -->
            <div class="pt-4 border-t border-neutral-200">
                <label class="block text-xs font-bold uppercase tracking-wider text-neutral-700 mb-1.5">Shipping &amp; Returns</label>
                <textarea name="shipping_returns" rows="3"
                          class="w-full px-4 py-2 text-xs border border-neutral-300 bg-white focus:outline-none focus:border-neutral-900"
                          placeholder="Product-specific dispatch timeline and return policy...">{{ old('shipping_returns', $product->shipping_returns) }}</textarea>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-4">
            <a href="{{ route('admin.products.index') }}" 
               class="px-5 py-2.5 rounded-none border border-neutral-300 text-neutral-600 hover:bg-neutral-100 text-sm font-semibold transition-colors">
                Cancel
            </a>
            <button type="submit" 
                    class="px-6 py-2.5 rounded-none bg-neutral-900 hover:bg-black text-white text-sm font-semibold transition-all shadow-none">
                {{ $isEdit ? 'Update Product' : 'Create Product' }}
            </button>
        </div>
    </form>
</div>
@endsection
