<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\MailFake;

class InvoiceService
{
    /**
     * Generate a GST Tax Invoice for a paid order.
     */
    public function generateForOrder(Order $order): Invoice
    {
        // Check DB directly (not just cached relation) to prevent duplicate invoices
        $existing = Invoice::where('order_id', $order->id)->first();
        if ($existing) {
            $order->setRelation('invoice', $existing);

            return $existing;
        }

        $year = Carbon::now()->year;
        $officialAddress = "Karunya,\nNo. 52/1307, St. James Road,\nThykoodam, Kochi,\nErnakulam, Kerala.\nKochi 682019, Kerala, India.";

        $sellerName = Setting::get('seller_name', 'MENAHEM') ?: 'MENAHEM';
        $sellerGstin = Setting::get('seller_gstin', '32DDLPP5032G1ZN') ?: '32DDLPP5032G1ZN';
        $sellerAddress = Setting::get('seller_address', $officialAddress) ?: $officialAddress;
        $sellerState = Setting::get('seller_state', 'Kerala') ?: 'Kerala';
        $sellerStateCode = Setting::get('seller_state_code', '32') ?: '32';
        $sellerPhone = Setting::get('seller_phone', '+91 8129 4620 45') ?: '+91 8129 4620 45';
        $sellerEmail = Setting::get('seller_email', 'info@menahem.co.in') ?: 'info@menahem.co.in';

        $createdNow = false;
        $invoice = DB::transaction(function () use (
            $order,
            $year,
            $sellerName,
            $sellerGstin,
            $sellerAddress,
            $sellerState,
            $sellerStateCode,
            $sellerPhone,
            $sellerEmail,
            &$createdNow
        ): Invoice {
            $lockedExisting = Invoice::where('order_id', $order->id)->lockForUpdate()->first();
            if ($lockedExisting) {
                return $lockedExisting;
            }

            $seq = Invoice::whereYear('created_at', $year)->count() + 1;
            do {
                $invoiceNumber = sprintf('INV-%d-%05d', $year, $seq);
                $seq++;
            } while (Invoice::where('invoice_number', $invoiceNumber)->exists());

            $createdNow = true;

            return Invoice::create([
                'order_id' => $order->id,
                'invoice_number' => $invoiceNumber,
                'invoice_date' => Carbon::now()->toDateString(),
                'user_id' => $order->user_id,
                'customer_type' => $order->customer_type,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_phone' => $order->customer_phone,
                'shipping_address' => $order->shipping_address,
                'billing_address' => $order->billing_address ?: $order->shipping_address,
                'customer_gstin' => $order->customer_gstin,
                'seller_name' => $sellerName,
                'seller_gstin' => $sellerGstin,
                'seller_address' => $sellerAddress,
                'seller_state' => $sellerState,
                'seller_state_code' => $sellerStateCode,
                'seller_phone' => $sellerPhone,
                'seller_email' => $sellerEmail,
                'subtotal' => (float) ($order->subtotal ?? 0),
                'discount' => (float) ($order->discount_amount ?? 0),
                'taxable_amount' => (float) ($order->taxable_amount ?? 0),
                'cgst_amount' => (float) ($order->cgst_amount ?? 0),
                'sgst_amount' => (float) ($order->sgst_amount ?? 0),
                'igst_amount' => (float) ($order->igst_amount ?? 0),
                'shipping_charges' => (float) ($order->shipping_fee ?? 0),
                'gateway_charges' => (float) ($order->gateway_fee ?? 0),
                'grand_total' => (float) ($order->grand_total ?? 0),
                'amount_paid' => (float) ($order->grand_total ?? 0),
                'payment_method' => $order->payment_method ?: 'Razorpay',
                'payment_reference' => $order->razorpay_payment_id ?: $order->order_number,
                'payment_status' => 'paid',
                'pdf_token' => Str::random(48),
            ]);
        });

        $order->setRelation('invoice', $invoice);
        if (! $createdNow) {
            return $invoice;
        }

        $invoiceNumber = $invoice->invoice_number;

        // Generate and save PDF
        $pdfOutput = null;
        try {
            $pdf = $this->renderPdf($invoice);
            $pdfOutput = $pdf->output();
            $fileName = "invoices/{$invoiceNumber}.pdf";
            Storage::disk('public')->put($fileName, $pdfOutput);
            $invoice->update(['pdf_path' => $fileName]);
        } catch (\Throwable $e) {
            Log::error('Invoice PDF generation failed: '.$e->getMessage());
        }

        // Email invoice to customer
        $order->setRelation('invoice', $invoice);
        $this->emailInvoice($invoice, $pdfOutput);

        return $invoice;
    }

    /**
     * Render the DomPDF object for an invoice.
     */
    public function renderPdf(Invoice $invoice)
    {
        $order = $invoice->order()->with('items')->first();

        return Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
            'order' => $order,
        ])->setPaper('a4', 'portrait')->setOption('defaultFont', 'DejaVu Sans');
    }

    /**
     * Send email notification with invoice details and PDF attachment to customer.
     */
    protected function emailInvoice(Invoice $invoice, ?string $pdfBytes = null): void
    {
        try {
            $invoice->loadMissing('order');

            $customerEmail = trim((string) ($invoice->customer_email ?? ''));
            if (
                $customerEmail === ''
                || ! filter_var($customerEmail, FILTER_VALIDATE_EMAIL)
                || str_ends_with(strtolower($customerEmail), '@menahem.local')
                || str_ends_with(strtolower($customerEmail), '@enquiry.local')
            ) {
                return;
            }

            $fromAddress = (string) config('mail.enquiry_from.address', 'info@menahem.co.in');
            $businessName = (string) (Setting::get('seller_name') ?: 'MENAHEM');

            $downloadUrl = route('invoices.download.token', ['token' => $invoice->pdf_token]);
            $pdfFullPath = $invoice->pdf_path && Storage::disk('public')->exists($invoice->pdf_path)
                ? Storage::disk('public')->path($invoice->pdf_path)
                : null;

            $pdfData = (! $pdfFullPath || ! is_file($pdfFullPath))
                ? ($pdfBytes ?? $this->renderPdf($invoice)->output())
                : null;

            $sendCallback = function ($message) use ($invoice, $customerEmail, $fromAddress, $businessName, $pdfFullPath, $pdfData): void {
                $message->from($fromAddress, $businessName)
                    ->to($customerEmail, $invoice->customer_name)
                    ->subject("Order Confirmed & Tax Invoice #{$invoice->invoice_number} for Order #{$invoice->order->order_number} - MENAHEM");

                if ($pdfFullPath && is_file($pdfFullPath)) {
                    $message->attach($pdfFullPath, [
                        'as' => "{$invoice->invoice_number}.pdf",
                        'mime' => 'application/pdf',
                    ]);
                } elseif (is_string($pdfData) && $pdfData !== '') {
                    $message->attachData($pdfData, "{$invoice->invoice_number}.pdf", [
                        'mime' => 'application/pdf',
                    ]);
                }
            };

            $billingMode = (string) ($invoice->shipping_address['billing_mode'] ?? '');
            $isManualOrder = $billingMode === 'manual_order';
            $isWalkIn = $billingMode === 'walk_in';

            $viewData = [
                'invoice' => $invoice,
                'downloadUrl' => $downloadUrl,
                'isManualOrder' => $isManualOrder,
                'isWalkIn' => $isWalkIn,
            ];

            if (Mail::getFacadeRoot() instanceof MailFake || (app()->runningUnitTests() && config('mail.default') === 'array')) {
                Mail::send('emails.invoice', $viewData, $sendCallback);
            } else {
                $health = app(InquiryReplyService::class)->getSmtpHealth();
                if (! $health['ready']) {
                    throw new \RuntimeException(implode(' ', $health['issues']));
                }

                Mail::mailer('smtp')->send('emails.invoice', $viewData, $sendCallback);
            }
        } catch (\Throwable $e) {
            Log::warning('Invoice email sending failed', [
                'invoice_id' => $invoice->id,
                'order_id' => $invoice->order_id,
                'customer_email' => $invoice->customer_email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
