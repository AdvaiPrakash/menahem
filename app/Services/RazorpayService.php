<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RazorpayService
{
    /**
     * Resolve the active Razorpay Key ID and Key Secret as a matched pair.
     * Prevents mixing a DB key_id with an .env key_secret (or vice versa).
     *
     * @return array{key_id: string, key_secret: string}
     */
    protected function resolveCredentialsPair(): array
    {
        $dbKeyId = trim((string) Setting::get('razorpay_key_id', ''));
        $dbKeySecret = trim((string) Setting::get('razorpay_key_secret', ''));

        $isPlaceholder = static fn (string $val): bool => $val === ''
            || str_contains(strtolower($val), 'placeholder');

        if (! $isPlaceholder($dbKeyId) && ! $isPlaceholder($dbKeySecret)) {
            return [
                'key_id' => $dbKeyId,
                'key_secret' => $dbKeySecret,
            ];
        }

        $envKeyId = trim((string) config('services.razorpay.key_id', ''));
        $envKeySecret = trim((string) config('services.razorpay.key_secret', ''));

        if (! $isPlaceholder($envKeyId) && ! $isPlaceholder($envKeySecret)) {
            return [
                'key_id' => $envKeyId,
                'key_secret' => $envKeySecret,
            ];
        }

        return [
            'key_id' => $dbKeyId,
            'key_secret' => $dbKeySecret,
        ];
    }

    /**
     * Get Razorpay Key ID from matched DB settings or config.
     */
    public function getKeyId(): string
    {
        return $this->resolveCredentialsPair()['key_id'];
    }

    /**
     * Get Razorpay Key Secret from matched DB settings or config.
     */
    public function getKeySecret(): string
    {
        return $this->resolveCredentialsPair()['key_secret'];
    }

    /**
     * Get Razorpay Webhook Secret from database settings, config, or key secret fallback.
     */
    public function getWebhookSecret(): string
    {
        $configured = trim((string) (Setting::get('razorpay_webhook_secret') ?: config('services.razorpay.webhook_secret', '')));

        return $configured !== '' ? $configured : $this->getKeySecret();
    }

    /**
     * Check if Razorpay integration is enabled.
     */
    public function isEnabled(): bool
    {
        return Setting::get('razorpay_status', 'enabled') === 'enabled';
    }

    /**
     * Get Razorpay mode ('test' or 'live').
     */
    public function getMode(): string
    {
        $mode = strtolower((string) (config('services.razorpay.mode') ?: Setting::get('razorpay_mode', 'test')));

        return $mode === 'live' ? 'live' : 'test';
    }

    /**
     * Determine whether simulated test payments are permitted in the current environment.
     */
    public function isSimulationAllowed(): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        return empty($this->getKeyId()) || empty($this->getKeySecret());
    }

    /**
     * Create a Razorpay Order through Razorpay REST API v1.
     *
     * @return array{success: bool, order_id?: string, amount?: int, currency?: string, simulated?: bool, error?: string}
     */
    public function createOrder(Order $order): array
    {
        if (! $this->isEnabled()) {
            return [
                'success' => false,
                'error' => 'Online payment gateway is currently disabled.',
            ];
        }

        $keyId = $this->getKeyId();
        $keySecret = $this->getKeySecret();
        $mode = $this->getMode();

        if ($keyId !== '' && $mode === 'test' && str_starts_with($keyId, 'rzp_live_')) {
            Log::error('Razorpay mode mismatch: test mode configured with live key_id.');

            return [
                'success' => false,
                'error' => 'Razorpay configuration mismatch: Test Mode is active with a Live Key ID.',
            ];
        }

        if ($keyId !== '' && $mode === 'live' && str_starts_with($keyId, 'rzp_test_')) {
            Log::error('Razorpay mode mismatch: live mode configured with test key_id.');

            return [
                'success' => false,
                'error' => 'Razorpay configuration mismatch: Live Mode is active with a Test Key ID.',
            ];
        }

        if (empty($keyId) || empty($keySecret)) {
            if (! $this->isSimulationAllowed()) {
                return [
                    'success' => false,
                    'error' => 'Payment gateway is not configured for production.',
                ];
            }

            // Test fallback simulation if credentials not yet configured in non-production
            $mockOrderId = 'order_sim_'.substr(md5($order->order_number.time()), 0, 14);
            $order->update(['razorpay_order_id' => $mockOrderId]);

            return [
                'success' => true,
                'order_id' => $mockOrderId,
                'amount' => (int) round($order->grand_total * 100),
                'currency' => 'INR',
                'simulated' => true,
            ];
        }

        try {
            // Amount in paise (1 INR = 100 paise)
            $amountInPaise = (int) round($order->grand_total * 100);

            $response = Http::withBasicAuth($keyId, $keySecret)
                ->timeout(15)
                ->post('https://api.razorpay.com/v1/orders', [
                    'amount' => $amountInPaise,
                    'currency' => 'INR',
                    'receipt' => $order->order_number,
                    'notes' => [
                        'order_id' => (string) $order->id,
                        'customer_name' => $order->customer_name,
                        'customer_email' => $order->customer_email,
                    ],
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $razorpayOrderId = $data['id'] ?? null;
                $order->update(['razorpay_order_id' => $razorpayOrderId]);

                return [
                    'success' => true,
                    'order_id' => $razorpayOrderId,
                    'amount' => $amountInPaise,
                    'currency' => 'INR',
                ];
            }

            Log::error('Razorpay order creation failed: '.$response->body());

            return [
                'success' => false,
                'error' => $response->json('error.description') ?? 'Payment gateway order creation failed.',
            ];
        } catch (\Throwable $e) {
            Log::error('Razorpay exception: '.$e->getMessage());

            return [
                'success' => false,
                'error' => 'Unable to connect to payment gateway. Please try again.',
            ];
        }
    }

    /**
     * Verify payment signature returned by Razorpay Checkout.
     */
    public function verifySignature(string $razorpayOrderId, string $razorpayPaymentId, string $signature): bool
    {
        $keySecret = $this->getKeySecret();

        // Simulated payments are strictly restricted to non-production test mode without live keys
        if (str_starts_with($razorpayOrderId, 'order_sim_')) {
            return $this->isSimulationAllowed();
        }

        if (empty($keySecret) || empty($signature)) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', "{$razorpayOrderId}|{$razorpayPaymentId}", $keySecret);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Verify Razorpay Webhook signature against raw request body.
     */
    public function verifyWebhookSignature(string $rawPayload, string $signature, ?string $webhookSecret = null): bool
    {
        $secret = $webhookSecret ?: $this->getWebhookSecret();

        if (empty($secret) || empty($signature)) {
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $rawPayload, $secret);

        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Fetch a payment entity from Razorpay REST API v1 for fee/method reconciliation.
     *
     * @return array<string, mixed>|null
     */
    public function fetchPayment(string $paymentId): ?array
    {
        if ($paymentId === '' || str_starts_with($paymentId, 'pay_sim_')) {
            return null;
        }

        $keyId = $this->getKeyId();
        $keySecret = $this->getKeySecret();
        $mode = $this->getMode();

        if ($keyId !== '' && $mode === 'test' && str_starts_with($keyId, 'rzp_live_')) {
            Log::error('Razorpay mode mismatch: test mode configured with live key_id.');

            return [
                'success' => false,
                'error' => 'Razorpay configuration mismatch: Test Mode is active with a Live Key ID.',
            ];
        }

        if ($keyId !== '' && $mode === 'live' && str_starts_with($keyId, 'rzp_test_')) {
            Log::error('Razorpay mode mismatch: live mode configured with test key_id.');

            return [
                'success' => false,
                'error' => 'Razorpay configuration mismatch: Live Mode is active with a Test Key ID.',
            ];
        }

        if (empty($keyId) || empty($keySecret)) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($keyId, $keySecret)
                ->timeout(10)
                ->get("https://api.razorpay.com/v1/payments/{$paymentId}");

            if ($response->successful()) {
                $data = $response->json();

                return is_array($data) ? $data : null;
            }

            Log::warning('Razorpay fetchPayment returned non-success status.', [
                'status' => $response->status(),
                'payment_id' => $paymentId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Razorpay fetchPayment exception: '.$e->getMessage(), [
                'payment_id' => $paymentId,
            ]);
        }

        return null;
    }

    /**
     * Extract non-sensitive payment details from a Razorpay payment entity.
     *
     * @param  array<string, mixed>  $paymentEntity
     * @return array<string, mixed>
     */
    public function sanitizePaymentDetails(array $paymentEntity): array
    {
        $card = is_array($paymentEntity['card'] ?? null) ? $paymentEntity['card'] : [];

        return array_filter([
            'id' => $paymentEntity['id'] ?? null,
            'order_id' => $paymentEntity['order_id'] ?? null,
            'method' => $paymentEntity['method'] ?? null,
            'status' => $paymentEntity['status'] ?? null,
            'amount' => $paymentEntity['amount'] ?? null,
            'currency' => $paymentEntity['currency'] ?? null,
            'bank' => $paymentEntity['bank'] ?? null,
            'wallet' => $paymentEntity['wallet'] ?? null,
            'vpa' => $paymentEntity['vpa'] ?? null,
            'card_last4' => $card['last4'] ?? null,
            'card_network' => $card['network'] ?? null,
            'captured' => $paymentEntity['captured'] ?? null,
            'fee' => $paymentEntity['fee'] ?? null,
            'tax' => $paymentEntity['tax'] ?? null,
            'settlement_id' => $paymentEntity['settlement_id'] ?? null,
            'created_at' => $paymentEntity['created_at'] ?? null,
        ], static fn ($value) => $value !== null && $value !== '');
    }

    /**
     * Format a human-readable payment method label from a Razorpay payment entity.
     *
     * @param  array<string, mixed>  $paymentEntity
     */
    public function formatPaymentMethod(array $paymentEntity, bool $isSimulated = false): string
    {
        if ($isSimulated) {
            return 'Simulated Test Payment';
        }

        $method = strtolower((string) ($paymentEntity['method'] ?? ''));

        return match ($method) {
            'upi' => 'Razorpay (UPI)',
            'card' => 'Razorpay (Card)',
            'netbanking' => 'Razorpay (Netbanking)',
            'wallet' => 'Razorpay (Wallet)',
            'emi' => 'Razorpay (EMI)',
            default => 'Razorpay',
        };
    }
}
