@props([
    'content' => [],
])

@php
    $brand = $content['BRAND'] ?? [];
    $whatsappUrl = $brand['whatsapp_url'] ?? 'https://wa.me/919876543210';
@endphp

<section id="contact" class="py-16 sm:py-24 bg-white border-b border-neutral-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        
        <x-reveal delay="100">
            <div class="rounded-lg bg-white border border-neutral-200 p-6 sm:p-10 lg:p-14 shadow-sm">
                
                <!-- Section Header (Centered on mobile, Left-aligned on websites) -->
                <div class="flex flex-col items-center lg:items-start text-center lg:text-left max-w-2xl mx-auto lg:mx-0 mb-10 sm:mb-14">
                    <div class="inline-flex items-center gap-2 px-3.5 py-1 rounded-md bg-neutral-100 text-[#2B3326] border border-neutral-200 text-xs font-bold uppercase tracking-wider mb-3.5 shadow-2xs mx-auto lg:mx-0">
                        <span>★</span>
                        <span>ATELIER CONCIERGE & STYLING</span>
                    </div>
                    <h2 class="text-3xl sm:text-4xl lg:text-5xl font-bold font-serif text-[#2B3326] tracking-tight leading-tight text-center lg:text-left">
                        Make Your Home More Beautiful
                    </h2>
                    <p class="text-xs sm:text-sm sm:text-base text-[#5C6654] mt-3 leading-relaxed font-medium text-center lg:text-left">
                        Have a question about bespoke drapery measurements, fabric samples, or custom bedding sets? Share your requirements and our interior styling concierge will guide you.
                    </p>
                </div>

                <!-- 2-Column Grid: Left Contact Form | Right Direct Assistance Cards -->
                <div
                    x-data="{
                        submitted: false,
                        loading: false,
                        errorMsg: '',
                        name: '',
                        email: '',
                        phone: '',
                        inquiryType: 'Curtains & Drapes',
                        message: '',
                        async submitForm() {
                            if (this.loading || this.submitted) {
                                return;
                            }
                            this.errorMsg = '';
                            if (!this.email.trim() && !this.phone.trim()) {
                                this.errorMsg = 'Please enter your email address or mobile number.';
                                return;
                            }
                            if (this.email.trim() && window.MenahemValidation && !window.MenahemValidation.validateEmail(this.email)) {
                                this.errorMsg = 'Please enter a valid email address.';
                                return;
                            }
                            if (this.phone.trim() && window.MenahemValidation) {
                                const phoneCheck = window.MenahemValidation.validatePhone(this.phone, 'India');
                                if (!phoneCheck.valid) {
                                    this.errorMsg = phoneCheck.message;
                                    return;
                                }
                                this.phone = phoneCheck.normalized || this.phone;
                            }
                            this.loading = true;
                            try {
                                const res = await fetch('{{ route('inquiries.store') }}', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                    },
                                    body: JSON.stringify({
                                        name: this.name,
                                        email: this.email,
                                        phone: this.phone,
                                        type: this.inquiryType,
                                        message: this.message
                                    })
                                });
                                const data = await res.json().catch(() => ({}));
                                if (!res.ok || data.success === false) {
                                    this.errorMsg = data.message || 'Unable to submit your enquiry right now. Please try again.';
                                    return;
                                }
                                this.submitted = true;
                            } catch (e) {
                                console.error('Inquiry submission error:', e);
                                this.errorMsg = 'Network error while sending your enquiry. Please try again.';
                            } finally {
                                this.loading = false;
                            }
                        }
                    }"
                    class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-start"
                >
                    
                    <!-- Left: Elegant Form -->
                    <div class="lg:col-span-7 bg-white p-6 sm:p-8 rounded-lg border border-neutral-200 shadow-xs">
                        <!-- Success Banner after Submission -->
                        <div x-show="submitted" x-cloak class="p-6 rounded-md bg-white border border-[#74826B] text-center shadow-sm">
                            <div class="w-10 h-10 rounded-md bg-[#74826B] text-white flex items-center justify-center mx-auto mb-3 shadow-sm text-xl font-bold">
                                ✓
                            </div>
                            <h3 class="text-lg font-bold font-serif text-[#2B3326]">Inquiry Received with Thanks!</h3>
                            <p class="text-xs sm:text-sm text-[#5C6654] mt-1.5 leading-relaxed font-medium">
                                Dear <strong x-text="name || 'Valued Guest'"></strong>, our design master has received your note regarding <span x-text="inquiryType" class="text-[#2B3326] font-semibold"></span> and will get in touch shortly via WhatsApp or Email.
                            </p>
                            <a
                                :href="'https://wa.me/919876543210?text=Hello%20Menahem!%20My%20name%20is%20' + encodeURIComponent(name) + '.%20I%20just%20submitted%20an%20inquiry%20regarding%20' + encodeURIComponent(inquiryType) + ':%20' + encodeURIComponent(message)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="mt-4 inline-flex items-center gap-2 px-5 py-2.5 rounded-md bg-[#25d366] text-white text-xs font-bold hover:bg-[#20ba5a] transition-all shadow-xs"
                            >
                                <span>Continue on WhatsApp Immediately</span>
                                <span>→</span>
                            </a>
                        </div>

                        <!-- Contact Form -->
                        <form x-show="!submitted" @submit.prevent="submitForm()" class="space-y-4 sm:space-y-5">
                            <!-- Row 1: Name & Phone -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-[#2B3326] uppercase tracking-wider mb-1.5">
                                        Your Full Name <span class="text-[#74826B]">*</span>
                                    </label>
                                    <input
                                        type="text"
                                        x-model="name"
                                        required
                                        placeholder="e.g. Radhika Sharma"
                                        class="w-full px-4 py-3 rounded-md bg-white border border-neutral-200 text-xs sm:text-sm text-[#2B3326] placeholder-[#5C6654]/50 focus:outline-hidden focus:border-[#74826B] focus:ring-1 focus:ring-[#74826B] transition-colors"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#2B3326] uppercase tracking-wider mb-1.5">
                                        Phone / WhatsApp <span class="text-[#74826B]">*</span>
                                    </label>
                                    <input
                                        type="tel"
                                        x-model="phone"
                                        required
                                        placeholder="+91 98765 43210"
                                        class="w-full px-4 py-3 rounded-md bg-white border border-neutral-200 text-xs sm:text-sm text-[#2B3326] placeholder-[#5C6654]/50 focus:outline-hidden focus:border-[#74826B] focus:ring-1 focus:ring-[#74826B] transition-colors"
                                    />
                                </div>
                            </div>

                            <!-- Row 2: Email & Category Selection -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-[#2B3326] uppercase tracking-wider mb-1.5">
                                        Email Address <span class="text-[#74826B]">*</span>
                                    </label>
                                    <input
                                        type="email"
                                        x-model="email"
                                        required
                                        placeholder="radhika@example.com"
                                        class="w-full px-4 py-3 rounded-md bg-white border border-neutral-200 text-xs sm:text-sm text-[#2B3326] placeholder-[#5C6654]/50 focus:outline-hidden focus:border-[#74826B] focus:ring-1 focus:ring-[#74826B] transition-colors"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#2B3326] uppercase tracking-wider mb-1.5">
                                        Interest / Requirement
                                    </label>
                                    <select
                                        x-model="inquiryType"
                                        class="w-full px-4 py-3 rounded-md bg-white border border-neutral-200 text-xs sm:text-sm text-[#2B3326] focus:outline-hidden focus:border-[#74826B] focus:ring-1 focus:ring-[#74826B] transition-colors cursor-pointer"
                                    >
                                        <option value="Curtains & Drapes">Curtains & Custom Drapes</option>
                                        <option value="Bedsheets & Dohars">Bedsheets & Mulmul Dohars</option>
                                        <option value="Bath Towels & Linens">Bath Towels & Table Linens</option>
                                        <option value="Fabric Swatch Kit">Request Fabric Swatch Kit</option>
                                        <option value="Hospitality Bulk Order">Bulk / Hotel Inquiry</option>
                                        <option value="General Styling Advice">General Styling Advice</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Row 3: Message / Notes -->
                            <div>
                                <label class="block text-xs font-bold text-[#2B3326] uppercase tracking-wider mb-1.5">
                                    Message or Specific Dimensions <span class="text-[#74826B]">*</span>
                                </label>
                                <textarea
                                    x-model="message"
                                    required
                                    rows="4"
                                    placeholder="Tell us about your room, window heights, fabric preferences, or questions..."
                                    class="w-full px-4 py-3 rounded-md bg-white border border-neutral-200 text-xs sm:text-sm text-[#2B3326] placeholder-[#5C6654]/50 focus:outline-hidden focus:border-[#74826B] focus:ring-1 focus:ring-[#74826B] transition-colors resize-none"
                                ></textarea>
                            </div>

                            <!-- Error Banner -->
                            <div x-show="errorMsg" x-cloak class="p-3 rounded-md bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold" x-text="errorMsg"></div>

                            <!-- Submit Button -->
                            <div class="pt-2 flex flex-col sm:flex-row items-center justify-between gap-3">
                                <button
                                    type="submit"
                                    :disabled="loading"
                                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2.5 px-8 py-3.5 rounded-md bg-[#74826B] hover:bg-[#636F5A] text-white text-xs sm:text-sm font-bold tracking-wide transition-all shadow-md shadow-[#74826B]/25 cursor-pointer active:scale-98 disabled:opacity-60"
                                >
                                    <span x-show="!loading">Send Consultation Request</span>
                                    <span x-show="loading" x-cloak>Sending...</span>
                                    <span x-show="!loading">↗</span>
                                </button>
                                <span class="text-[11px] text-[#5C6654] font-medium">
                                    Protected by privacy guarantee • No spam
                                </span>
                            </div>
                        </form>
                    </div>

                    <!-- Right: Direct Styling Concierge Cards -->
                    <div class="lg:col-span-5 space-y-4">
                        
                        <!-- WhatsApp Direct Concierge Card -->
                        <div class="p-6 rounded-lg bg-white border border-neutral-200 shadow-xs flex flex-col justify-between">
                            <div>
                                <span class="text-[10px] uppercase font-bold tracking-wider text-[#74826B]">Fastest Response</span>
                                <h3 class="text-base sm:text-lg font-bold font-serif text-[#2B3326] mt-1">
                                    Need Real-Time Guidance?
                                </h3>
                                <p class="text-xs text-[#5C6654] mt-1.5 leading-relaxed font-medium">
                                    Chat directly with our senior fabric stylist on WhatsApp. Share room photos for instant drapery sizing recommendations.
                                </p>
                            </div>
                            <div class="mt-4 pt-4 border-t border-neutral-200">
                                <a
                                    href="{{ $whatsappUrl }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="w-full flex items-center justify-center gap-2 py-3 px-5 rounded-md bg-[#25d366] hover:bg-[#20ba5a] text-white text-xs font-bold tracking-wide transition-all shadow-sm"
                                >
                                    <svg class="w-4.5 h-4.5 fill-current" viewBox="0 0 24 24">
                                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/>
                                    </svg>
                                    <span>Chat with Stylist on WhatsApp</span>
                                    <span>→</span>
                                </a>
                            </div>
                        </div>

                        <!-- Contact Details List -->
                        <div class="p-6 rounded-lg bg-white border border-neutral-200 shadow-xs space-y-3.5 text-xs">
                            <div class="flex items-start gap-3">
                                <span class="text-[#74826B] text-sm mt-0.5">📞</span>
                                <div>
                                    <strong class="block text-[#2B3326]">Styling Helpline</strong>
                                    <span class="text-[#5C6654] font-medium">+91 98765 43210 (Mon – Sat, 9:30 AM – 8:00 PM IST)</span>
                                </div>
                            </div>
                            <div class="flex items-start gap-3">
                                <span class="text-[#74826B] text-sm mt-0.5">✉️</span>
                                <div>
                                    <strong class="block text-[#2B3326]">Email Concierge</strong>
                                    <span class="text-[#5C6654] font-medium">care@menahemhome.in</span>
                                </div>
                            </div>
                            <div class="flex items-start gap-3">
                                <span class="text-[#74826B] text-sm mt-0.5">✂️</span>
                                <div>
                                    <strong class="block text-[#2B3326]">Bespoke Tailoring Studio</strong>
                                    <span class="text-[#5C6654] font-medium">Pan-India door-to-door delivery & custom stitches</span>
                                </div>
                            </div>
                        </div>

                    </div>

                </div>

            </div>
        </x-reveal>

    </div>
</section>
