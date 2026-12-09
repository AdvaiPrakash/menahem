<?php

namespace App\Rules;

use App\Support\PhoneNumberNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class PhoneNumber implements ValidationRule
{
    public function __construct(
        protected ?string $country = 'India'
    ) {}

    /**
     * Run the validation rule.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $raw = trim((string) $value);
        if ($raw === '') {
            return;
        }

        if (preg_match('/[a-zA-Z]/', $raw)) {
            $fail('Phone number must not contain alphabetic characters.');

            return;
        }

        if (PhoneNumberNormalizer::normalize($raw, $this->country) !== null) {
            return;
        }

        if (PhoneNumberNormalizer::isIndia($this->country)) {
            $fail('Please enter a valid 10-digit Indian mobile number (with or without +91).');
        } else {
            $fail('Please enter a valid international phone number (7 to 15 digits).');
        }
    }
}
