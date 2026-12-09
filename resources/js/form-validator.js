/**
 * Menahem Unified Frontend Form Validation & Phone Normalization Utility
 * Covers Storefront & Admin Panel forms, Indian/International phone validation,
 * file upload checks, password confirmation, and duplicate-submit protection.
 */

const ALLOWED_IMAGE_TYPES = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/gif'];
const ALLOWED_IMAGE_EXTS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

export function isIndianCountry(country) {
    const c = String(country ?? 'India').trim().toLowerCase();
    return c === '' || c === 'india' || c === 'in' || c === '+91';
}

export function validateEmail(value) {
    const trimmed = String(value ?? '').trim();
    if (!trimmed) return false;
    return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(trimmed);
}

export function validatePhone(value, country = 'India') {
    const raw = String(value ?? '').trim();
    if (!raw) {
        return { valid: false, normalized: null, message: 'Phone number is required.' };
    }

    if (/[a-zA-Z]/.test(raw)) {
        return { valid: false, normalized: null, message: 'Phone number must not contain alphabetic characters.' };
    }

    if (!/^[\d\s\-\+\(\)\.]+$/.test(raw)) {
        return { valid: false, normalized: null, message: 'Phone number contains invalid characters.' };
    }

    const digits = raw.replace(/\D+/g, '');
    if (!digits) {
        return { valid: false, normalized: null, message: 'Please enter a valid phone number.' };
    }

    if (isIndianCountry(country)) {
        let national = digits;
        if (raw.startsWith('+91')) {
            national = digits.slice(2);
        } else if (digits.length === 12 && digits.startsWith('91')) {
            national = digits.slice(2);
        } else if (digits.length === 11 && digits.startsWith('0')) {
            national = digits.slice(1);
        }

        if (national.length < 10) {
            return { valid: false, normalized: null, message: 'Indian mobile number must be 10 digits (too few digits).' };
        }
        if (national.length > 10) {
            return { valid: false, normalized: null, message: 'Indian mobile number must be 10 digits (too many digits).' };
        }
        if (!/^[6-9]\d{9}$/.test(national)) {
            return { valid: false, normalized: null, message: 'Please enter a valid 10-digit Indian mobile number starting with 6-9.' };
        }

        return { valid: true, normalized: `+91${national}`, message: '' };
    }

    if (digits.length < 7 || digits.length > 15) {
        return { valid: false, normalized: null, message: 'Please enter a valid international phone number (7 to 15 digits).' };
    }

    return {
        valid: true,
        normalized: raw.startsWith('+') ? `+${digits}` : digits,
        message: '',
    };
}

function getFieldCountry(input) {
    const form = input.form;
    if (!form) return 'India';
    const countryEl = form.querySelector('[name="shipping_country"], [name="country"]');
    return countryEl ? countryEl.value : 'India';
}

function isPhoneInput(input) {
    if (input.type === 'tel' || input.hasAttribute('data-phone-validate')) return true;
    const name = (input.getAttribute('name') || '').toLowerCase();
    return name === 'phone' || name === 'customer_phone' || name === 'supplier_phone' || name === 'seller_phone';
}

function showFieldError(input, message) {
    input.classList.add('border-rose-500', 'ring-1', 'ring-rose-500');
    input.setAttribute('aria-invalid', 'true');

    const parent = input.parentElement || input;
    let errEl = parent.querySelector(':scope > .menahem-field-error');
    if (!errEl) {
        errEl = document.createElement('p');
        errEl.className = 'menahem-field-error text-xs text-rose-600 mt-1 font-medium';
        parent.appendChild(errEl);
    }
    errEl.textContent = message;
}

function clearFieldError(input) {
    input.classList.remove('border-rose-500', 'ring-1', 'ring-rose-500');
    input.removeAttribute('aria-invalid');
    const parent = input.parentElement || input;
    const errEl = parent.querySelector(':scope > .menahem-field-error');
    if (errEl) {
        errEl.remove();
    }
}

function validateSingleInput(input) {
    if (input.disabled || input.type === 'hidden' || input.type === 'submit' || input.type === 'button') {
        return true;
    }

    const value = input.type === 'checkbox' || input.type === 'radio' ? (input.checked ? '1' : '') : input.value;
    const trimmed = String(value ?? '').trim();

    if (input.hasAttribute('required') && trimmed === '') {
        showFieldError(input, 'This field is required.');
        return false;
    }

    if (trimmed === '' && input.type !== 'file') {
        clearFieldError(input);
        return true;
    }

    if (input.type === 'email' && !validateEmail(trimmed)) {
        showFieldError(input, 'Please enter a valid email address.');
        return false;
    }

    if (isPhoneInput(input)) {
        const res = validatePhone(trimmed, getFieldCountry(input));
        if (!res.valid) {
            showFieldError(input, res.message);
            return false;
        }
    }

    if (input.minLength > 0 && trimmed.length < input.minLength) {
        showFieldError(input, `Must be at least ${input.minLength} characters.`);
        return false;
    }

    if (input.maxLength > 0 && trimmed.length > input.maxLength) {
        showFieldError(input, `Must not exceed ${input.maxLength} characters.`);
        return false;
    }

    if (input.getAttribute('name') === 'password_confirmation' && input.form) {
        const pwd = input.form.querySelector('[name="password"]');
        if (pwd && pwd.value !== input.value) {
            showFieldError(input, 'Passwords do not match.');
            return false;
        }
    }

    if (input.type === 'number') {
        const num = Number(trimmed);
        if (Number.isNaN(num)) {
            showFieldError(input, 'Please enter a valid numeric value.');
            return false;
        }
        if (input.min !== '' && num < Number(input.min)) {
            showFieldError(input, `Value must be at least ${input.min}.`);
            return false;
        }
        if (input.max !== '' && num > Number(input.max)) {
            showFieldError(input, `Value must not exceed ${input.max}.`);
            return false;
        }
    }

    if (input.type === 'date' && input.getAttribute('name') === 'expires_at' && input.form) {
        const startEl = input.form.querySelector('[name="starts_at"]');
        if (startEl && startEl.value && input.value < startEl.value) {
            showFieldError(input, 'End date must be on or after the start date.');
            return false;
        }
    }

    if (input.type === 'file' && input.files && input.files.length > 0) {
        const maxMb = Number(input.dataset.maxSizeMb || 5);
        const maxBytes = maxMb * 1024 * 1024;
        const isImageField = (input.accept || '').includes('image') || (input.name || '').includes('image') || (input.name || '').includes('gallery');

        for (const file of input.files) {
            if (file.size > maxBytes) {
                showFieldError(input, `File "${file.name}" exceeds the ${maxMb}MB size limit.`);
                return false;
            }
            if (isImageField) {
                const ext = (file.name.split('.').pop() || '').toLowerCase();
                if (!ALLOWED_IMAGE_TYPES.includes(file.type) && !ALLOWED_IMAGE_EXTS.includes(ext)) {
                    showFieldError(input, 'Only JPG, PNG, WebP, and GIF images are allowed.');
                    return false;
                }
            }
        }
    }

    clearFieldError(input);
    return true;
}

export function initFormValidation() {
    window.MenahemValidation = {
        validatePhone,
        validateEmail,
        isIndianCountry,
        validateInput: validateSingleInput,
    };

    const forms = document.querySelectorAll('form');
    forms.forEach((form) => {
        if (form.dataset.validationBound === 'true') return;
        form.dataset.validationBound = 'true';

        // Skip GET search/filter forms from required/submit-lock blocking
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method === 'GET' || form.hasAttribute('data-no-auto-validate')) {
            return;
        }

        // Prevent alphabetic characters in phone inputs
        form.querySelectorAll('input').forEach((input) => {
            if (isPhoneInput(input)) {
                input.setAttribute('inputmode', 'tel');
                input.addEventListener('input', () => {
                    const cleaned = input.value.replace(/[a-zA-Z]/g, '');
                    if (cleaned !== input.value) {
                        input.value = cleaned;
                    }
                    if (input.hasAttribute('aria-invalid')) {
                        validateSingleInput(input);
                    }
                });
            } else {
                input.addEventListener('input', () => {
                    if (input.hasAttribute('aria-invalid')) {
                        validateSingleInput(input);
                    }
                });
            }

            input.addEventListener('blur', () => {
                if (input.value !== '' || input.hasAttribute('aria-invalid')) {
                    validateSingleInput(input);
                }
            });
        });

        // Skip native submit hijack on Alpine-driven forms (@submit.prevent)
        const hasAlpineSubmit = Array.from(form.attributes).some((attr) => attr.name.startsWith('@submit') || attr.name.startsWith('x-on:submit'));
        if (hasAlpineSubmit) {
            return;
        }

        form.addEventListener('submit', (e) => {
            if (form.dataset.submitting === 'true') {
                e.preventDefault();
                return;
            }

            let allValid = true;
            let firstInvalid = null;
            const inputs = form.querySelectorAll('input, select, textarea');
            inputs.forEach((input) => {
                if (!validateSingleInput(input)) {
                    allValid = false;
                    if (!firstInvalid) firstInvalid = input;
                }
            });

            if (!allValid) {
                e.preventDefault();
                if (firstInvalid && typeof firstInvalid.focus === 'function') {
                    firstInvalid.focus();
                }
                return;
            }

            // Lock form against accidental duplicate submissions and show loading state
            form.dataset.submitting = 'true';
            const submitBtns = form.querySelectorAll('button[type="submit"], input[type="submit"]');
            submitBtns.forEach((btn) => {
                btn.disabled = true;
                btn.classList.add('opacity-75', 'cursor-not-allowed');
                if (btn.tagName === 'BUTTON' && !btn.dataset.originalHtml) {
                    btn.dataset.originalHtml = btn.innerHTML;
                    const loadingText = btn.dataset.loadingText || 'Processing...';
                    btn.innerHTML = `<span class="inline-flex items-center gap-2"><svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg><span>${loadingText}</span></span>`;
                }
            });
        });
    });
}
