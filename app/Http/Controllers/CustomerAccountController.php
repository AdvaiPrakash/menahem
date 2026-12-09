<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\InfluencerCommissionService;
use App\Services\RazorpayService;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerAccountController extends Controller
{
    public function __construct(
        protected RazorpayService $razorpayService,
        protected StockService $stockService,
        protected InfluencerCommissionService $commissionService,
    ) {}

    /**
     * Display customer order history.
     */
    public function orders(Request $request): View
    {
        $content = require resource_path('content.php');
        $user = Auth::user();

        $orders = $this->scopeToCustomer(Order::query(), $user)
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

        $order = $this->scopeToCustomer(Order::query()->where('order_number', $orderNumber), $user)
            ->with(['items', 'invoice'])
            ->firstOrFail();

        return view('account.order-detail', [
            'content' => $content,
            'user' => $user,
            'order' => $order,
        ]);
    }

    /**
     * Cancel an eligible customer order and restore reserved/deducted stock.
     */
    public function cancelOrder(Request $request, string $orderNumber): RedirectResponse
    {
        $user = Auth::user();

        $order = $this->scopeToCustomer(Order::query()->where('order_number', $orderNumber), $user)
            ->firstOrFail();

        $result = DB::transaction(function () use ($order): array {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->isCancelled()) {
                return ['ok' => false, 'message' => 'This order is already cancelled.'];
            }

            if (! in_array($lockedOrder->order_status, ['placed', 'confirmed', 'processing'], true)) {
                return ['ok' => false, 'message' => 'Orders that have been shipped or delivered cannot be cancelled online.'];
            }

            $lockedOrder->order_status = 'cancelled';
            $lockedOrder->save();

            $this->stockService->restoreStockForOrder(
                $lockedOrder,
                "Order #{$lockedOrder->order_number} cancelled by customer"
            );

            $this->commissionService->syncOrderStatus($lockedOrder);

            return ['ok' => true, 'order' => $lockedOrder];
        });

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', "Order #{$order->order_number} has been cancelled.");
    }

    /**
     * Initialize or resume Razorpay payment for an unpaid customer order.
     */
    public function payNow(Request $request, string $orderNumber): JsonResponse
    {
        $user = Auth::user();

        $order = $this->scopeToCustomer(Order::query()->where('order_number', $orderNumber), $user)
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

    /**
     * Scope an order query strictly to the authenticated customer.
     */
    protected function scopeToCustomer(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user): void {
            $q->where('user_id', $user->id);
            if (! empty($user->email)) {
                $q->orWhereRaw('LOWER(customer_email) = ?', [strtolower(trim((string) $user->email))]);
            }
        });
    }
}
