<?php

namespace App\Services;

use App\Mail\NewOrderNotificationMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;

class OrderEmailService
{
    public function __construct(
        protected InquiryReplyService $inquiryReplyService,
        protected EmailDispatchService $dispatchService,
        protected EmailErrorSanitizer $sanitizer,
    ) {}

    /**
     * Queue a single New Order Placed email to configured admin recipients (default: info@menahem.co.in).
     */
    public function sendNewOrderAdminNotification(Order $order): void
    {
        $order->loadMissing('items');
        $defaultRecipient = (string) config('mail.enquiry_from.address', 'info@menahem.co.in');
        $rawRecipients = (string) (Setting::get('order_notification_emails') ?: $defaultRecipient);
        $recipients = collect(preg_split('/[\s,;]+/', $rawRecipients) ?: [])
            ->map(static fn (string $email): string => strtolower(trim($email)))
            ->filter(static fn (string $email): bool => $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values();

        if ($recipients->isEmpty()) {
            $recipients = collect([$defaultRecipient]);
        }

        $businessName = (string) (Setting::get('seller_name') ?: 'MENAHEM');

        foreach ($recipients as $recipient) {
            try {
                $this->dispatchService->enqueue([
                    'idempotency_key' => "order_new_admin:{$order->id}:{$recipient}",
                    'email_type' => 'order_new_admin',
                    'emailable' => $order,
                    'mailable_class' => NewOrderNotificationMail::class,
                    'payload' => ['order_id' => $order->id],
                    'recipient_email' => $recipient,
                    'recipient_name' => $businessName,
                    'subject' => "New Order Placed – #{$order->order_number}",
                ]);
            } catch (\Throwable $e) {
                Log::warning('New order admin email notification failed to queue', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'recipient' => $recipient,
                    'error' => $this->sanitizer->sanitize($e->getMessage()),
                ]);
            }
        }
    }

    /**
     * Queue an Order Fulfillment Status update email to the customer.
     */
    public function sendOrderStatusUpdate(Order $order, string $previousStatus = ''): void
    {
        $customerEmail = trim((string) ($order->customer_email ?? ''));
        if ($customerEmail === '' || ! filter_var($customerEmail, FILTER_VALIDATE_EMAIL) || str_ends_with($customerEmail, '@menahem.local')) {
            return;
        }

        $order->loadMissing('items');
        $statusLabel = ucfirst((string) $order->order_status);

        try {
            $this->dispatchService->enqueue([
                'idempotency_key' => "order_status:{$order->id}:{$order->order_status}",
                'email_type' => 'order_status',
                'emailable' => $order,
                'mailable_class' => OrderStatusUpdatedMail::class,
                'payload' => [
                    'order_id' => $order->id,
                    'previous_status' => $previousStatus,
                ],
                'recipient_email' => $customerEmail,
                'recipient_name' => $order->customer_name,
                'subject' => "Order #{$order->order_number} Status: {$statusLabel} – MENAHEM",
            ]);
        } catch (\Throwable $e) {
            Log::warning('Order status update email failed to queue', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->order_status,
                'error' => $this->sanitizer->sanitize($e->getMessage()),
            ]);
        }
    }
}
