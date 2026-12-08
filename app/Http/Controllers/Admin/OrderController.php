<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Services\AdminLiveDataService;
use App\Services\InfluencerCommissionService;
use App\Services\InvoiceService;
use App\Services\OrderEmailService;
use App\Services\StockService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function __construct(
        protected InvoiceService $invoiceService,
        protected AdminLiveDataService $liveDataService,
        protected OrderEmailService $orderEmailService,
        protected StockService $stockService
    ) {}

    /**
     * Display a listing of orders.
     */
    public function index(Request $request): View
    {
        return view('admin.orders.index', $this->liveDataService->getOrdersData($request));
    }

    /**
     * Display the specified order details.
     */
    public function show(Order $order): View
    {
        $order->load(['items.product', 'invoice', 'coupon', 'user']);

        $emailLogs = EmailLog::where(function ($query) use ($order): void {
            $query->where(function ($q) use ($order): void {
                $q->where('emailable_type', Order::class)
                    ->where('emailable_id', $order->id);
            });

            if ($order->invoice) {
                $query->orWhere(function ($q) use ($order): void {
                    $q->where('emailable_type', Invoice::class)
                        ->where('emailable_id', $order->invoice->id);
                });
            }
        })->latest('id')->get();

        return view('admin.orders.show', [
            'order' => $order,
            'invoice' => $order->invoice,
            'emailLogs' => $emailLogs,
        ]);
    }

    /**
     * Update order status, payment status, tracking information, and admin notes.
     */
    public function updateStatus(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'order_status' => ['required', 'string', 'in:placed,processing,confirmed,shipped,delivered,cancelled'],
            'payment_status' => ['required', 'string', 'in:paid,pending,failed,refunded'],
            'tracking_info' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $previousOrderStatus = (string) $order->order_status;
        $trackingInfo = trim((string) ($validated['tracking_info'] ?? ''));
        $adminNotes = trim((string) ($validated['notes'] ?? ''));

        DB::transaction(function () use ($order, $validated, $trackingInfo, $adminNotes, &$previousOrderStatus): void {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();
            $previousOrderStatus = (string) $lockedOrder->order_status;

            $lockedOrder->order_status = $validated['order_status'];
            $lockedOrder->payment_status = $validated['payment_status'];

            if ($validated['payment_status'] === 'paid' && ! $lockedOrder->paid_at) {
                $lockedOrder->paid_at = now();
            }

            if ($trackingInfo !== '' && $adminNotes !== '') {
                $lockedOrder->notes = "Tracking: {$trackingInfo}\n{$adminNotes}";
            } elseif ($trackingInfo !== '') {
                $existingNotes = trim((string) $lockedOrder->notes);
                $lockedOrder->notes = $existingNotes !== ''
                    ? "Tracking: {$trackingInfo}\n{$existingNotes}"
                    : "Tracking: {$trackingInfo}";
            } elseif ($adminNotes !== '') {
                $lockedOrder->notes = $adminNotes;
            }

            $lockedOrder->save();

            // Auto-generate invoice if order is marked paid and doesn't have an invoice yet
            if ($lockedOrder->payment_status === 'paid') {
                $this->invoiceService->generateForOrder($lockedOrder);
            }

            // Keep stock synchronized when payment is marked paid or order is cancelled/refunded
            if ($lockedOrder->payment_status === 'paid' && $lockedOrder->order_status !== 'cancelled') {
                $this->stockService->deductStockForOrder($lockedOrder);
            } elseif (
                ($lockedOrder->order_status === 'cancelled' || $lockedOrder->payment_status === 'refunded')
                && StockMovement::where('order_id', $lockedOrder->id)->where('movement_type', 'sold')->exists()
            ) {
                $this->stockService->restoreStockForOrder($lockedOrder, "Order #{$lockedOrder->order_number} cancelled from Admin");
            }
        });

        $order->refresh();

        app(InfluencerCommissionService::class)->syncOrderStatus($order);

        // Send fulfillment status email to customer only when order_status changed
        if ($previousOrderStatus !== (string) $order->order_status) {
            $this->orderEmailService->sendOrderStatusUpdate($order, $previousOrderStatus);
        }

        $message = "Order #{$order->order_number} status updated successfully.";

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'order_status' => $order->order_status,
                'payment_status' => $order->payment_status,
                'notes' => $order->notes,
                'paid_at' => $order->paid_at?->format('d M Y, h:i A'),
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Download or generate invoice PDF directly from order screen.
     */
    public function downloadInvoice(Order $order): Response|RedirectResponse
    {
        $invoice = $order->invoice;

        if (! $invoice) {
            // Auto generate invoice if needed
            $invoice = $this->invoiceService->generateForOrder($order);
        }

        $pdf = $this->invoiceService->renderPdf($invoice);

        return $pdf->download("invoice-{$invoice->invoice_number}.pdf");
    }

    /**
     * Download courier address label PDF for the selected order.
     */
    public function downloadAddressLabel(Order $order): Response
    {
        $data = $this->buildAddressLabelData($order);
        $pdf = Pdf::loadView('admin.orders.address-label-pdf', $data)
            ->setPaper('a4', 'portrait');

        return $pdf->download("address-label-{$order->order_number}.pdf");
    }

    /**
     * Render printable courier address label page for direct browser printing.
     */
    public function printAddressLabel(Order $order): View
    {
        return view('admin.orders.address-label-print', $this->buildAddressLabelData($order));
    }

    /**
     * Assemble sender (FROM) and customer delivery (TO) details for an order label.
     *
     * @return array<string, mixed>
     */
    protected function buildAddressLabelData(Order $order): array
    {
        $officialAddress = "Karunya,\nNo. 52/1307, St. James Road,\nThykoodam, Kochi,\nErnakulam, Kerala.\nKochi 682019, Kerala, India.";
        $sellerAddress = Setting::get('seller_address', $officialAddress) ?: $officialAddress;
        $sellerPincode = Setting::get('seller_pincode', '') ?: '';
        if ($sellerPincode === '' && preg_match('/\b(\d{6})\b/', $sellerAddress, $m) === 1) {
            $sellerPincode = $m[1];
        }

        $from = [
            'name' => Setting::get('seller_name', 'MENAHEM') ?: 'MENAHEM',
            'address' => $sellerAddress,
            'phone' => Setting::get('seller_phone', '+91 8129 4620 45') ?: '+91 8129 4620 45',
            'pincode' => $sellerPincode ?: '682019',
        ];

        $shipping = is_array($order->shipping_address) ? $order->shipping_address : [];
        $addressLines = array_values(array_filter([
            trim((string) ($shipping['address_line1'] ?? '')),
            trim((string) ($shipping['address_line2'] ?? '')),
        ], static fn (string $line): bool => $line !== ''));

        $to = [
            'name' => $shipping['full_name'] ?? $order->customer_name ?? 'Customer',
            'address' => implode(', ', $addressLines),
            'city' => $shipping['city'] ?? '',
            'state' => $shipping['state'] ?? '',
            'country' => $shipping['country'] ?? 'India',
            'pincode' => $shipping['pin_code'] ?? $shipping['pincode'] ?? '',
            'phone' => $shipping['phone'] ?? $order->customer_phone ?? '',
        ];

        return [
            'order' => $order->loadMissing('items'),
            'from' => $from,
            'to' => $to,
        ];
    }
}
