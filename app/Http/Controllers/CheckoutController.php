<?php

namespace App\Http\Controllers;

use App\Models\ClearanceItem;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Setting;
use App\Rules\PhoneNumber;
use App\Services\CouponService;
use App\Services\OrderEmailService;
use App\Services\OrderPaymentCompletionService;
use App\Services\PincodeService;
use App\Services\RazorpayService;
use App\Services\ShippingCalculationService;
use App\Services\StockService;
use App\Services\TaxCalculationService;
use App\Support\Countries;
use App\Support\PhoneNumberNormalizer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function __construct(
        protected CouponService $couponService,
        protected TaxCalculationService $taxService,
        protected RazorpayService $razorpayService,
        protected StockService $stockService,
        protected PincodeService $pincodeService,
        protected ShippingCalculationService $shippingService,
        protected OrderEmailService $orderEmailService,
        protected OrderPaymentCompletionService $paymentCompletionService
    ) {}

    /**
     * Show Checkout Page.
     */
    public function index(): View
    {
        $content = require resource_path('content.php');
        $user = Auth::user();
        $states = TaxCalculationService::STATES;
        $razorpayKeyId = $this->razorpayService->getKeyId();
        $shippingSettings = $this->shippingService->getSettings();
        $hasActiveCoupons = $this->couponService->hasActiveEligibleCoupons();

        return view('checkout.index', [
            'content' => $content,
            'user' => $user,
            'states' => $states,
            'countries' => Countries::all(),
            'razorpayKeyId' => $razorpayKeyId,
            'shippingSettings' => $shippingSettings,
            'hasActiveCoupons' => $hasActiveCoupons,
        ]);
    }

    /**
     * Look up PIN / postal code details and detect country when requested.
     */
    public function lookupPincode(Request $request): JsonResponse
    {
        $pincode = (string) $request->query('pincode', '');
        $country = $request->query('country');

        if ($country !== null || $request->boolean('detect_country')) {
            $result = $this->pincodeService->detectCountryByPostalCode($pincode, $country);

            return response()->json($result, ($result['valid'] ?? false) ? 200 : 422);
        }

        $result = $this->pincodeService->lookup($pincode);

        return response()->json($result, $result['valid'] ? 200 : 422);
    }

    /**
     * Validate offer code via AJAX.
     */
    public function validateCoupon(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:0'],
        ]);

        $result = $this->couponService->validate($validated['code'], (float) $validated['amount']);

        return response()->json($result);
    }

    /**
     * Calculate financial totals via AJAX (including server-side distance shipping).
     */
    public function calculateTotals(Request $request): JsonResponse
    {
        $request->validate([
            'items' => ['nullable', 'array'],
        ]);

        $items = $request->input('items', []);
        $couponCode = $request->input('coupon_code');
        $customerState = (string) ($request->input('shipping_state') ?: $request->input('state', 'Maharashtra'));
        $shippingPin = trim((string) $request->input('shipping_pin_code', ''));
        $shippingCountry = trim((string) $request->input('shipping_country', 'India'));

        $subtotal = 0.0;
        $itemsWithGst = [];

        foreach ($items as $item) {
            $qty = max(1, (int) ($item['quantity'] ?? 1));
            $productId = $this->resolveProductId($item);
            $product = $productId
                ? (ClearanceItem::tableExists() ? Product::with('clearanceItem')->find($productId) : Product::find($productId))
                : null;
            $price = $product ? $product->effectivePrice() : max(0.0, (float) ($item['price'] ?? 0));
            $subtotal += ($price * $qty);

            $itemsWithGst[] = [
                'id' => $product?->id ?? $productId ?? ($item['id'] ?? null),
                'name' => $product?->name ?? ($item['name'] ?? 'Product'),
                'price' => $price,
                'quantity' => $qty,
                'gst_rate' => (float) ($product?->gst_rate ?? ($item['gst_rate'] ?? 5.0)),
            ];
        }

        $discount = 0.0;
        $couponMessage = null;
        $couponValid = false;

        if (! empty($couponCode)) {
            $couponResult = $this->couponService->validate($couponCode, $subtotal);
            if ($couponResult['valid']) {
                $discount = $couponResult['discount'];
                $couponValid = true;
                $couponMessage = $couponResult['message'];
            } else {
                $couponMessage = $couponResult['message'];
            }
        }

        $shippingCalculated = false;
        $shippingError = null;
        $shippingMessage = 'Enter a 6-digit delivery PIN code to calculate shipping.';
        $shippingResult = null;
        $shippingOverride = 0.0;

        if ($shippingPin !== '') {
            $shippingResult = $this->shippingService->calculateForAddress([
                'pincode' => $shippingPin,
                'country' => $shippingCountry,
                'address_line1' => $request->input('shipping_address_line1'),
                'address_line2' => $request->input('shipping_address_line2'),
                'city' => $request->input('shipping_city'),
                'state' => $customerState,
            ]);

            if ($shippingResult['determined']) {
                $shippingCalculated = true;
                $shippingOverride = (float) $shippingResult['shipping_fee'];
                $shippingMessage = (string) $shippingResult['message'];
            } else {
                $shippingError = (string) $shippingResult['message'];
                $shippingMessage = $shippingError;
            }
        }

        $calc = $this->taxService->calculate($itemsWithGst, $discount, $customerState, 999.0, 99.0, $shippingOverride);

        return response()->json(array_merge($calc, [
            'shipping_fee' => $shippingCalculated ? $calc['shipping_fee'] : null,
            'shipping_calculated' => $shippingCalculated,
            'shipping_error' => $shippingError,
            'shipping_message' => $shippingMessage,
            'shipping_country' => $shippingResult['country'] ?? ($shippingCountry ?: null),
            'is_international' => (bool) ($shippingResult['is_international'] ?? false),
            'distance_km' => $shippingResult['distance_km'] ?? null,
            'free_distance_km' => $shippingResult['free_distance_km'] ?? null,
            'charge_per_km' => $shippingResult['charge_per_km'] ?? null,
            'billable_distance_km' => $shippingResult['billable_distance_km'] ?? null,
            'distance_source' => $shippingResult['distance_source'] ?? null,
            'coupon_valid' => $couponValid,
            'coupon_message' => $couponMessage,
        ]));
    }

    /**
     * Create Order and initialize Razorpay Order ID.
     */
    public function createOrder(Request $request): JsonResponse
    {
        $requestedCountry = trim((string) $request->input('shipping_country', 'India'));
        $isIndia = $requestedCountry === '' || strcasecmp($requestedCountry, 'India') === 0 || strcasecmp($requestedCountry, 'IN') === 0;

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required'],
            'items.*.name' => ['required', 'string'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.custom_size' => ['nullable', 'string'],
            'items.*.image' => ['nullable', 'string'],

            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:30', new PhoneNumber($requestedCountry)],
            'customer_type' => ['nullable', 'string', 'in:guest,registered,google'],

            'shipping_address_line1' => ['required', 'string', 'max:255'],
            'shipping_address_line2' => ['nullable', 'string', 'max:255'],
            'shipping_city' => ['required', 'string', 'max:100'],
            'shipping_state' => ['required', 'string', 'max:100'],
            'shipping_country' => ['nullable', 'string', 'max:120'],
            'shipping_pin_code' => $isIndia
                ? ['required', 'string', 'regex:/^[1-9]\d{5}$/']
                : ['required', 'string', 'regex:/^[A-Za-z0-9\s\-]{2,14}$/'],

            'billing_same_as_shipping' => ['boolean'],
            'billing_address_line1' => ['required_if:billing_same_as_shipping,false', 'required_if:billing_same_as_shipping,0', 'nullable', 'string', 'max:255'],
            'billing_address_line2' => ['nullable', 'string', 'max:255'],
            'billing_city' => ['required_if:billing_same_as_shipping,false', 'required_if:billing_same_as_shipping,0', 'nullable', 'string', 'max:100'],
            'billing_state' => ['required_if:billing_same_as_shipping,false', 'required_if:billing_same_as_shipping,0', 'nullable', 'string', 'max:100'],
            'billing_pin_code' => ['required_if:billing_same_as_shipping,false', 'required_if:billing_same_as_shipping,0', 'nullable', 'string', 'max:20'],

            'coupon_code' => ['nullable', 'string'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
        ], [
            'shipping_pin_code.regex' => 'Please enter a valid 6-digit Indian delivery PIN code.',
        ]);

        // 1. Stock check
        $stockCheck = $this->stockService->validateStockAvailability($validated['items']);
        if (! $stockCheck['success']) {
            return response()->json([
                'success' => false,
                'message' => implode(' ', $stockCheck['errors']),
            ], 422);
        }

        // 2. Prepare items with server-verified pricing (including active clearance discounts) & GST info
        $itemsWithGst = [];
        $subtotal = 0.0;
        foreach ($validated['items'] as $item) {
            $qty = (int) $item['quantity'];
            $productId = $this->resolveProductId($item);
            $product = $productId
                ? (ClearanceItem::tableExists()
                    ? Product::with('clearanceItem')->find($productId)
                    : Product::find($productId))
                : null;
            if (! $product) {
                return response()->json([
                    'success' => false,
                    'message' => 'One or more selected products are no longer available.',
                ], 422);
            }
            $price = $product->effectivePrice();
            $subtotal += ($price * $qty);

            $itemsWithGst[] = [
                'id' => $product?->id ?? $productId,
                'name' => $product?->name ?? $item['name'],
                'sku' => $product?->sku,
                'hsn_code' => $product?->hsn_code ?? '6304',
                'price' => $price,
                'quantity' => $qty,
                'gst_rate' => (float) ($product?->gst_rate ?? 5.0),
                'custom_size' => $item['custom_size'] ?? null,
                'image' => $item['image'] ?? ($product?->image ?? null),
            ];
        }

        // 3. Backend Coupon Validation (Never trust frontend discount amounts)
        $coupon = null;
        $discount = 0.0;
        if (! empty($validated['coupon_code'])) {
            $couponResult = $this->couponService->validate($validated['coupon_code'], $subtotal);
            if ($couponResult['valid']) {
                $coupon = $couponResult['coupon'];
                $discount = $couponResult['discount'];
            }
        }

        // 4. Server-side Distance & Shipping Calculation (Never trust frontend shipping charges)
        $shippingResult = $this->shippingService->calculateForAddress([
            'pincode' => $validated['shipping_pin_code'],
            'country' => $validated['shipping_country'] ?? 'India',
            'address_line1' => $validated['shipping_address_line1'],
            'address_line2' => $validated['shipping_address_line2'] ?? null,
            'city' => $validated['shipping_city'],
            'state' => $validated['shipping_state'],
        ]);

        if (! $shippingResult['determined']) {
            return response()->json([
                'success' => false,
                'message' => $shippingResult['message'] ?? 'Unable to verify delivery PIN code or calculate shipping distance.',
            ], 422);
        }

        // 5. Tax and Totals Calculation
        $customerState = $this->pincodeService->normalizeStateName($validated['shipping_state']);
        $calc = $this->taxService->calculate(
            $itemsWithGst,
            $discount,
            $customerState,
            999.0,
            99.0,
            (float) $shippingResult['shipping_fee']
        );

        // 6. Build shipping and billing address payloads
        $shippingAddress = [
            'full_name' => $validated['customer_name'],
            'phone' => $validated['customer_phone'],
            'email' => $validated['customer_email'],
            'address_line1' => $validated['shipping_address_line1'],
            'address_line2' => $validated['shipping_address_line2'] ?? null,
            'city' => $validated['shipping_city'],
            'state' => $customerState,
            'country' => $shippingResult['country'] ?? ($validated['shipping_country'] ?? 'India'),
            'pin_code' => $validated['shipping_pin_code'],
            'distance_km' => $shippingResult['distance_km'],
            'distance_source' => $shippingResult['distance_source'],
        ];

        $billingSame = $request->boolean('billing_same_as_shipping', true);
        $billingAddress = $billingSame ? $shippingAddress : [
            'full_name' => $validated['customer_name'],
            'phone' => $validated['customer_phone'],
            'email' => $validated['customer_email'],
            'address_line1' => $validated['billing_address_line1'] ?? $validated['shipping_address_line1'],
            'address_line2' => $validated['billing_address_line2'] ?? null,
            'city' => $validated['billing_city'] ?? $validated['shipping_city'],
            'state' => $validated['billing_state'] ?? $validated['shipping_state'],
            'pin_code' => $validated['billing_pin_code'] ?? $validated['shipping_pin_code'],
        ];

        // Customer Type
        $user = Auth::user();
        $customerType = 'guest';
        if ($user) {
            $customerType = $user->google_id ? 'google' : 'registered';
        }

        // Build a deterministic fingerprint for this checkout attempt to prevent duplicate pending orders
        $normalizedEmail = strtolower(trim($validated['customer_email']));
        $validated['customer_phone'] = PhoneNumberNormalizer::normalize($validated['customer_phone'], $requestedCountry) ?? trim($validated['customer_phone']);
        $fingerprintPayload = [
            'user_id' => $user?->id,
            'email' => $normalizedEmail,
            'phone' => $validated['customer_phone'],
            'pin' => $validated['shipping_pin_code'],
            'coupon' => $coupon?->code,
            'grand_total' => $calc['grand_total'],
            'items' => collect($calc['items'])->map(static fn (array $i): array => [
                'id' => $i['id'] ?? null,
                'qty' => $i['quantity'],
                'price' => $i['price'],
                'custom_size' => $i['custom_size'] ?? null,
            ])->values()->all(),
        ];
        $fingerprint = hash('sha256', json_encode($fingerprintPayload, JSON_THROW_ON_ERROR));
        $idempotencyKey = trim((string) ($validated['idempotency_key'] ?? ''));
        $sessionId = $request->hasSession() ? $request->session()->getId() : 'stateless';
        $dedupeCacheKey = $idempotencyKey !== ''
            ? "checkout_idemp:{$idempotencyKey}:{$fingerprint}"
            : "checkout_fp:{$sessionId}:{$fingerprint}";

        // 6. Reuse an existing recent pending order for the exact same checkout attempt, or create one atomically
        $lock = Cache::lock("lock:{$dedupeCacheKey}", 10);
        $createdNewOrder = false;

        $order = $lock->block(5, function () use (
            $dedupeCacheKey,
            $user,
            $customerType,
            $validated,
            $normalizedEmail,
            $shippingAddress,
            $billingAddress,
            $calc,
            $coupon,
            &$createdNewOrder
        ): Order {
            $existingOrderId = Cache::get($dedupeCacheKey);
            if ($existingOrderId) {
                $existingOrder = Order::find($existingOrderId);
                if ($existingOrder && in_array($existingOrder->payment_status, ['pending', 'failed'], true) && $existingOrder->order_status === 'placed') {
                    return $existingOrder;
                }
            }

            $recentDuplicate = Order::query()
                ->where('customer_email', $normalizedEmail)
                ->whereIn('payment_status', ['pending', 'failed'])
                ->where('order_status', 'placed')
                ->where('grand_total', $calc['grand_total'])
                ->where('created_at', '>=', Carbon::now()->subMinutes(10))
                ->latest('id')
                ->first();

            if ($recentDuplicate && $recentDuplicate->items()->count() === count($calc['items'])) {
                Cache::put($dedupeCacheKey, $recentDuplicate->id, now()->addMinutes(15));

                return $recentDuplicate;
            }

            $orderNumber = 'ORD-'.Carbon::now()->format('Ymd').'-'.strtoupper(Str::random(6));

            $created = DB::transaction(function () use (
                $orderNumber,
                $user,
                $customerType,
                $validated,
                $normalizedEmail,
                $shippingAddress,
                $billingAddress,
                $calc,
                $coupon
            ) {
                $order = Order::create([
                    'order_number' => $orderNumber,
                    'user_id' => $user?->id,
                    'customer_type' => $customerType,
                    'customer_name' => $validated['customer_name'],
                    'customer_email' => $normalizedEmail,
                    'customer_phone' => $validated['customer_phone'],
                    'shipping_address' => $shippingAddress,
                    'billing_address' => $billingAddress,
                    'customer_gstin' => null,
                    'subtotal' => $calc['subtotal'],
                    'coupon_id' => $coupon?->id,
                    'coupon_code' => $coupon?->code,
                    'discount_amount' => $calc['discount'],
                    'taxable_amount' => $calc['taxable_amount'],
                    'cgst_amount' => $calc['cgst_amount'],
                    'sgst_amount' => $calc['sgst_amount'],
                    'igst_amount' => $calc['igst_amount'],
                    'total_tax' => $calc['total_tax'],
                    'shipping_fee' => $calc['shipping_fee'],
                    'gateway_fee' => $calc['gateway_fee'],
                    'grand_total' => $calc['grand_total'],
                    'currency' => 'INR',
                    'payment_status' => 'pending',
                    'order_status' => 'placed',
                    'billing_type' => 'website',
                    'payment_method' => 'Razorpay',
                ]);

                foreach ($calc['items'] as $itemData) {
                    OrderItem::create([
                        'order_id' => $order->id,
                        'product_id' => $itemData['id'] ?? null,
                        'product_name' => $itemData['name'],
                        'sku' => $itemData['sku'] ?? null,
                        'hsn_code' => $itemData['hsn_code'] ?? '6304',
                        'unit_price' => $itemData['price'],
                        'quantity' => $itemData['quantity'],
                        'discount' => $itemData['discount'] ?? 0,
                        'taxable_value' => $itemData['taxable_value'],
                        'gst_rate' => $itemData['gst_rate'],
                        'cgst_amount' => $itemData['cgst_amount'],
                        'sgst_amount' => $itemData['sgst_amount'],
                        'igst_amount' => $itemData['igst_amount'],
                        'total_amount' => $itemData['total_amount'],
                        'custom_size' => $itemData['custom_size'] ?? null,
                        'image' => $itemData['image'] ?? null,
                    ]);
                }

                return $order;
            });

            Cache::put($dedupeCacheKey, $created->id, now()->addMinutes(15));
            $createdNewOrder = true;

            return $created;
        });

        if ($request->hasSession()) {
            $request->session()->put("checkout_orders.{$order->order_number}", true);
        }

        // 7. Initialize Razorpay Order (or reuse existing Razorpay Order ID on retry)
        if (! empty($order->razorpay_order_id)) {
            $isSimulated = (bool) $order->is_simulated_payment
                || str_starts_with((string) $order->razorpay_order_id, 'order_sim_');

            if ($isSimulated && ! $this->razorpayService->isSimulationAllowed()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment gateway is not configured for production.',
                ], 500);
            }

            $razorpayOrder = [
                'success' => true,
                'order_id' => $order->razorpay_order_id,
                'amount' => (int) round($order->grand_total * 100),
                'currency' => $order->currency ?: 'INR',
                'simulated' => $isSimulated,
            ];
        } else {
            $razorpayOrder = $this->razorpayService->createOrder($order);
        }

        if (! $razorpayOrder['success']) {
            $errorMsg = (string) ($razorpayOrder['error'] ?? 'Payment gateway could not initialize.');
            $this->paymentCompletionService->markFailed($order, 'Payment initiation failed: '.$errorMsg);

            return response()->json([
                'success' => false,
                'order_number' => $order->order_number,
                'message' => $errorMsg,
            ], 502);
        }

        // Send New Order Placed admin notification only after payment initiation succeeds
        if ($createdNewOrder) {
            $this->orderEmailService->sendNewOrderAdminNotification($order);
        }

        $isSimulated = (bool) ($razorpayOrder['simulated'] ?? false)
            || str_starts_with((string) ($razorpayOrder['order_id'] ?? ''), 'order_sim_');

        if ($isSimulated) {
            $order->update([
                'is_simulated_payment' => true,
                'payment_method' => 'Simulated Test Payment',
            ]);
        }

        return response()->json([
            'success' => true,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'razorpay_order_id' => $razorpayOrder['order_id'],
            'amount' => $razorpayOrder['amount'],
            'currency' => $razorpayOrder['currency'],
            'razorpay_key_id' => $this->razorpayService->getKeyId(),
            'is_simulated' => $isSimulated,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'customer_phone' => $order->customer_phone,
            'business_name' => Setting::get('seller_name', 'MENAHEM'),
        ]);
    }

    /**
     * Verify payment signature from Razorpay Checkout.
     */
    public function verifyPayment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string'],
            'razorpay_order_id' => ['required', 'string'],
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ]);

        $order = Order::where('order_number', $validated['order_number'])->first();

        if (! $order) {
            return response()->json([
                'success' => false,
                'message' => 'Order not found.',
            ], 404);
        }

        // Idempotency check: if already paid, do not re-process
        if ($order->isPaid()) {
            if ($request->hasSession()) {
                $request->session()->put("checkout_orders.{$order->order_number}", true);
            }

            return response()->json([
                'success' => true,
                'redirect_url' => route('checkout.confirmation', ['orderNumber' => $order->order_number]),
            ]);
        }

        // Verify the payment order reference matches the order stored on our server
        if (empty($order->razorpay_order_id) || ! hash_equals((string) $order->razorpay_order_id, $validated['razorpay_order_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Payment order reference mismatch.',
            ], 400);
        }

        $isSimulated = (bool) $order->is_simulated_payment
            || str_starts_with((string) $validated['razorpay_order_id'], 'order_sim_')
            || str_starts_with((string) $validated['razorpay_payment_id'], 'pay_sim_');

        if ($isSimulated && ! $this->razorpayService->isSimulationAllowed()) {
            return response()->json([
                'success' => false,
                'message' => 'Simulated payments are not permitted in this environment.',
            ], 403);
        }

        // Verify Razorpay signature
        $validSignature = $this->razorpayService->verifySignature(
            $validated['razorpay_order_id'],
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature']
        );

        if (! $validSignature) {
            $this->paymentCompletionService->markFailed($order, 'Signature verification failed');

            return response()->json([
                'success' => false,
                'message' => 'Payment signature verification failed. Please contact support.',
            ], 400);
        }

        $paymentEntity = ! $isSimulated
            ? ($this->razorpayService->fetchPayment($validated['razorpay_payment_id']) ?? [])
            : [];

        $this->paymentCompletionService->completePaidOrder(
            $order,
            $validated['razorpay_payment_id'],
            $validated['razorpay_signature'],
            $isSimulated,
            $paymentEntity,
        );

        if ($request->hasSession()) {
            $request->session()->put("checkout_orders.{$order->order_number}", true);
        }

        return response()->json([
            'success' => true,
            'redirect_url' => route('checkout.confirmation', ['orderNumber' => $order->order_number]),
        ]);
    }

    /**
     * Record a client-reported Razorpay payment failure so the customer can safely retry.
     */
    public function recordPaymentFailure(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number' => ['required', 'string'],
            'razorpay_order_id' => ['required', 'string'],
            'error_description' => ['nullable', 'string', 'max:400'],
        ]);

        $order = Order::where('order_number', $validated['order_number'])->first();
        if (! $order || empty($order->razorpay_order_id) || ! hash_equals((string) $order->razorpay_order_id, $validated['razorpay_order_id'])) {
            return response()->json(['success' => false], 404);
        }

        if (! $order->isPaid()) {
            $reason = trim((string) ($validated['error_description'] ?? ''));
            $this->paymentCompletionService->markFailed(
                $order,
                $reason !== '' ? 'Payment failed: '.$reason : 'Payment failed during checkout.'
            );
        }

        return response()->json(['success' => true]);
    }

    /**
     * Display Order Confirmation Page.
     */
    public function confirmation(Request $request, string $orderNumber): View
    {
        $content = require resource_path('content.php');
        $order = Order::where('order_number', $orderNumber)->with(['items', 'invoice'])->firstOrFail();
        $user = Auth::user();

        $hasSessionAccess = $request->hasSession() && $request->session()->has("checkout_orders.{$order->order_number}");
        $ownsById = $user !== null && $order->user_id !== null && (int) $user->id === (int) $order->user_id;
        $ownsByEmail = $user !== null
            && ! empty($user->email)
            && ! empty($order->customer_email)
            && strcasecmp((string) $user->email, (string) $order->customer_email) === 0;

        if (! $hasSessionAccess && ! $ownsById && ! $ownsByEmail && ! ($user?->isAdmin())) {
            abort(403, 'Unauthorized access to order confirmation.');
        }

        return view('checkout.confirmation', [
            'content' => $content,
            'order' => $order,
            'invoice' => $order->invoice,
        ]);
    }

    /**
     * Resolve the numeric product ID from a cart or Buy Now item payload.
     *
     * @param  array<string, mixed>  $item
     */
    protected function resolveProductId(array $item): ?int
    {
        $raw = $item['product_id'] ?? $item['id'] ?? null;
        if (is_numeric($raw)) {
            $id = (int) $raw;

            return $id > 0 ? $id : null;
        }

        if (is_string($raw) && preg_match('/^(\d+)-/', $raw, $matches) === 1) {
            $id = (int) $matches[1];

            return $id > 0 ? $id : null;
        }

        return null;
    }
}
