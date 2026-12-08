<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Setting;
use App\Services\RazorpayService;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CustomerAccountController extends Controller
{
    public function __construct(
        protected RazorpayService $razorpayService,
        protected StockService $stockService,
    ) {}

    /**
     * Display customer order history.
     */
    public function orders(Request $request): View
    {
        $content = require resource_path('content.php');
        $user = Auth::user();

        $orders = Order::where(function ($q) use ($user) {
            $q->where('user_id', $user->id)
                ->orWhere('customer_email', $user->email);
        })
            ->with(['items', 'invoice'])
            ->orderBy('id', 'desc')
            ->paginate(10);

        return view('account.orders', [
            'content' => $content,
            'user' => $user,
            'orders' => $orders,
        ]);
    }

    /**
     * Display details of a specific order.
     */
    public function showOrder(string $orderNumber): View
    {
        $content = require resource_path('content.php');
        $user = Auth::user();

        $order = Order::where('order_number', $orderNumber)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('customer_email', $user->email);
            })
            ->with(['items', 'invoice'])
            ->firstOrFail();

        return view('account.order-detail', [
            'content' => $content,
            'user' => $user,
            'order' => $order,
        ]);
    }

    /**
     * Initialize or resume Razorpay payment for an unpaid customer order.
     */
    public function payNow(Request $request, string $orderNumber): JsonResponse
    {
        $user = Auth::user();

        $order = Order::where('order_number', $orderNumber)
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('customer_email', $user->email);
            })
            ->with('items')
            ->firstOrFail();

        if ($order->isPaid()) {
            return response()->json([
                'success' => false,
                'already_paid' => true,
                'message' => 'This order is already paid.',
                'redirect_url' => route('checkout.confirmation', ['orderNumber' => $order->order_number]),
            ], 409);
        }

        if ($order->isCancelled()) {
            return response()->json([
                'success' => false,
                'message' => 'Cancelled orders cannot be paid.',
            ], 422);
        }

        // Re-validate stock before retrying payment
        $itemsPayload = $order->items->map(static fn ($item): array => [
            'id' => $item->product_id,
            'name' => $item->product_name,
            'quantity' => $item->quantity,
        ])->all();

        $stockCheck = $this->stockService->validateStockAvailability($itemsPayload);
        if (! $stockCheck['success']) {
            return response()->json([
                'success' => false,
                'message' => implode(' ', $stockCheck['errors']),
            ], 422);
        }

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
            return response()->json([
                'success' => false,
                'message' => $razorpayOrder['error'] ?? 'Payment gateway could not initialize.',
            ], 500);
        }

        $isSimulated = (bool) ($razorpayOrder['simulated'] ?? false)
            || str_starts_with((string) ($razorpayOrder['order_id'] ?? ''), 'order_sim_');

        if ($request->hasSession()) {
            $request->session()->put("checkout_orders.{$order->order_number}", true);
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
}
