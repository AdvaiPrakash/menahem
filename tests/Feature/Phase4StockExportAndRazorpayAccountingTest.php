<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Product;
use App\Models\RazorpayTransaction;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\RazorpayAccountingService;
use App\Services\TaxCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase4StockExportAndRazorpayAccountingTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_excel_and_pdf_export_respect_filters_and_do_not_modify_stock(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $inStock = Product::create([
            'name' => 'Silk Quilt',
            'slug' => 'silk-quilt',
            'sku' => 'SKU-QUILT-1',
            'category' => 'Bedding',
            'category_slug' => 'bedding',
            'price' => '₹3,000',
            'numeric_price' => 3000,
            'stock_quantity' => 25,
            'low_stock_threshold' => 10,
            'in_stock' => true,
        ]);

        $outStock = Product::create([
            'name' => 'Zero Stock Runner',
            'slug' => 'zero-stock-runner',
            'sku' => 'SKU-RUN-0',
            'category' => 'Table',
            'category_slug' => 'table',
            'price' => '₹800',
            'numeric_price' => 800,
            'stock_quantity' => 0,
            'low_stock_threshold' => 10,
            'in_stock' => false,
        ]);

        $movementsBefore = StockMovement::count();

        // Excel export
        $xlsxResp = $this->actingAs($admin)->get(route('admin.stock.export-excel', ['stock_status' => 'out_of_stock']));
        $xlsxResp->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsxResp->headers->get('content-type')
        );
        // Valid ZIP/XLSX magic bytes "PK"
        $this->assertStringStartsWith('PK', $xlsxResp->getContent());

        // PDF export
        $pdfResp = $this->actingAs($admin)->get(route('admin.stock.export-pdf', ['search' => 'Silk']));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));

        // Stock quantities and movements must remain unchanged
        $this->assertSame(25, $inStock->fresh()->stock_quantity);
        $this->assertSame(0, $outStock->fresh()->stock_quantity);
        $this->assertSame($movementsBefore, StockMovement::count());
    }

    public function test_customer_never_charged_razorpay_fee_and_expense_reconciliation_works(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        // Even if legacy settings had customer_charged 2.36%, customer must still pay exact order amount
        Setting::set('gateway_fee_mode', 'customer_charged', 'payment');
        Setting::set('gateway_fee_percent', '2.36', 'payment');

        $taxService = app(TaxCalculationService::class);
        $calc = $taxService->calculate([
            ['price' => 1000.0, 'quantity' => 1, 'gst_rate' => 5.0],
        ], 0.0, 'Maharashtra', 999.0, 99.0, 0.0, true);

        $this->assertSame(0.0, $calc['gateway_fee']);
        $this->assertSame(1000.0, $calc['grand_total']);

        $order = Order::create([
            'order_number' => 'ORD-RZP-1000',
            'customer_name' => 'Meera',
            'customer_email' => 'meera@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => ['city' => 'Mumbai', 'state' => 'Maharashtra', 'pin_code' => '400051'],
            'subtotal' => 1000,
            'gateway_fee' => 0,
            'grand_total' => 1000,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
            'payment_method' => 'Razorpay',
            'razorpay_payment_id' => 'pay_test_123',
            'paid_at' => now(),
        ]);

        $accounting = app(RazorpayAccountingService::class);
        // Recording pending twice must not create duplicates
        $tx1 = $accounting->recordPendingFromOrder($order);
        $tx2 = $accounting->recordPendingFromOrder($order);
        $this->assertSame($tx1->id, $tx2->id);
        $this->assertSame('pending', $tx1->reconciliation_status);
        $this->assertSame(0.0, $tx1->total_deduction);

        // Reconcile with actual Razorpay payment entity (2360 paise total fee, 360 paise GST)
        $reconciled = $accounting->reconcileFromRazorpayPaymentEntity($order, [
            'id' => 'pay_test_123',
            'fee' => 2360,
            'tax' => 360,
            'settlement_id' => 'setl_abc_99',
        ]);

        $this->assertSame(1, RazorpayTransaction::count());
        $this->assertSame('reconciled', $reconciled->reconciliation_status);
        $this->assertSame(RazorpayAccountingService::EXPENSE_CATEGORY, $reconciled->expense_category);
        $this->assertSame(20.0, $reconciled->gateway_fee);
        $this->assertSame(3.60, $reconciled->gateway_tax);
        $this->assertSame(23.60, $reconciled->total_deduction);
        $this->assertSame(976.40, $reconciled->net_settlement_amount);

        // Admin Razorpay Charges report page loads
        $this->actingAs($admin)->get(route('admin.accounts.razorpay-charges'))
            ->assertOk()
            ->assertSee('ORD-RZP-1000')
            ->assertSee('976.40');
    }
}
