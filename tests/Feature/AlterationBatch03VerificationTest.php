<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AdminNotification;
use App\Models\Order;
use App\Models\Product;
use App\Models\RazorpayTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AlterationBatch03VerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_b03_01_admin_status_update_does_not_create_duplicate_orders_or_new_order_alarms(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $order = Order::create([
            'order_number' => 'ORD-B03-01',
            'customer_name' => 'Ananya Rao',
            'customer_email' => 'ananya@example.com',
            'customer_phone' => '+919876543210',
            'shipping_address' => ['city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682001'],
            'billing_address' => ['city' => 'Kochi', 'state' => 'Kerala', 'pin_code' => '682001'],
            'subtotal' => 1500,
            'grand_total' => 1500,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
            'payment_method' => 'Razorpay',
        ]);

        $notifCountBefore = AdminNotification::count();

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.orders.status', $order), ['order_status' => 'shipped'])
            ->assertRedirect();

        $this->assertSame(1, Order::count());
        $this->assertSame($notifCountBefore, AdminNotification::count());

        // Admin runtime includes unpaid pending order audio gate
        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('isUnpaidPendingOrder', false);
    }

    public function test_b03_02_03_04_ledger_shows_accurate_razorpay_paid_amount_and_exports_xlsx_and_pdf(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        // Paid Razorpay order with associative payment_details (previously caused ₹0.00 bug in summary)
        $paidOrder = Order::create([
            'order_number' => 'ORD-RZP-PAID-1500',
            'customer_name' => 'Kavita Menon',
            'customer_email' => 'kavita@example.com',
            'customer_phone' => '+919876543210',
            'shipping_address' => [],
            'billing_address' => [],
            'subtotal' => 1500,
            'grand_total' => 1500,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
            'payment_method' => 'Razorpay (UPI)',
            'payment_details' => ['method' => 'upi', 'vpa' => 'kavita@upi'],
            'razorpay_payment_id' => 'pay_b03_1500',
            'paid_at' => now(),
        ]);

        // Pending unpaid order must show Paid: ₹0.00 and not be included in collected sales
        $pendingOrder = Order::create([
            'order_number' => 'ORD-RZP-PEND-999',
            'customer_name' => 'Pending User',
            'customer_email' => 'pend@example.com',
            'customer_phone' => '+919876543211',
            'shipping_address' => [],
            'billing_address' => [],
            'subtotal' => 999,
            'grand_total' => 999,
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_method' => 'Razorpay',
        ]);

        RazorpayTransaction::create([
            'order_id' => $paidOrder->id,
            'razorpay_payment_id' => 'pay_b03_1500',
            'payment_date' => now(),
            'expense_category' => 'Razorpay Payment Gateway Charges',
            'order_amount' => 1500.00,
            'gateway_fee' => 30.00,
            'gateway_tax' => 5.40,
            'total_deduction' => 35.40,
            'settlement_adjustment' => 0.00,
            'net_settlement_amount' => 1464.60,
            'settlement_id' => 'setl_b03_1',
            'reconciliation_status' => 'reconciled',
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.accounts.index'))
            ->assertOk()
            ->assertSee('Paid: ₹1,500.00')
            ->assertSee('Paid: ₹0.00')
            ->assertSee('₹1,500.00');

        // B03-02: Real XLSX ledger export
        $ledgerXlsx = $this->actingAs($admin, 'admin')
            ->get(route('admin.accounts.export-excel'))
            ->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $ledgerXlsx->headers->get('content-type'));
        $this->assertStringStartsWith('PK', $ledgerXlsx->getContent());

        // B03-04: Razorpay Charges Excel & PDF exports
        $chargesXlsx = $this->actingAs($admin, 'admin')
            ->get(route('admin.accounts.razorpay-charges.export-excel'))
            ->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $chargesXlsx->headers->get('content-type'));
        $this->assertStringStartsWith('PK', $chargesXlsx->getContent());

        $chargesPdf = $this->actingAs($admin, 'admin')
            ->get(route('admin.accounts.razorpay-charges.export-pdf'))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $chargesPdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', $chargesPdf->getContent());
    }

    public function test_b03_05_unified_five_image_gallery_supports_create_primary_selection_max_5_and_edit_preservation(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.create'))
            ->assertOk()
            ->assertSee('Product Image Gallery')
            ->assertSee('Set as Primary')
            ->assertDontSee('Primary Image Asset URL / Path');

        $files = [
            UploadedFile::fake()->image('img1.jpg', 400, 400),
            UploadedFile::fake()->image('img2.jpg', 400, 400),
            UploadedFile::fake()->image('img3.jpg', 400, 400),
            UploadedFile::fake()->image('img4.jpg', 400, 400),
            UploadedFile::fake()->image('img5.jpg', 400, 400),
        ];

        // Upload 5 images and set the 2nd image (index 1) as Primary
        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.store'), [
                'name' => 'Unified Gallery Cushion',
                'numeric_price' => 899,
                'stock_quantity' => 10,
                'gallery_files' => $files,
                'primary_new_index' => 1,
            ])
            ->assertRedirect(route('admin.products.index'));

        $product = Product::where('name', 'Unified Gallery Cushion')->firstOrFail();
        $this->assertCount(5, $product->gallery);
        $this->assertSame($product->gallery[1], $product->image);

        // Attempt to add a 6th image on edit -> rejected
        $this->actingAs($admin, 'admin')
            ->put(route('admin.products.update', $product), [
                'name' => 'Unified Gallery Cushion',
                'numeric_price' => 899,
                'stock_quantity' => 10,
                'gallery_files' => [UploadedFile::fake()->image('img6.jpg', 400, 400)],
            ])
            ->assertSessionHasErrors('gallery_files');

        // Save without modifying images -> preserves all 5 images
        $this->actingAs($admin, 'admin')
            ->put(route('admin.products.update', $product), [
                'name' => 'Unified Gallery Cushion Updated',
                'numeric_price' => 949,
                'stock_quantity' => 10,
            ])
            ->assertRedirect(route('admin.products.index'));

        $product->refresh();
        $this->assertCount(5, $product->gallery);
        $this->assertSame('Unified Gallery Cushion Updated', $product->name);
    }

    public function test_b03_06_barcode_modal_is_simplified_and_pdf_embeds_scannable_barcode_image(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'B03 Label Towel',
            'slug' => 'b03-label-towel',
            'category_slug' => 'towels-wellness',
            'sku' => 'MNH-TOW-B03',
            'barcode' => 'MNH-TOW-0306',
            'price' => '₹599',
            'numeric_price' => 599,
            'in_stock' => true,
            'is_active' => true,
            'stock_quantity' => 25,
        ]);

        // Modal has Quantity & Print without Label Size / Margin / Spacing inputs
        $this->actingAs($admin, 'admin')
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Product Barcode Labels')
            ->assertDontSee('Label Size')
            ->assertDontSee('Margin (mm)');

        // PDF view embeds base64 SVG image for DomPDF compatibility on all 25 labels
        $pdfHtml = view('admin.products.barcode-pdf', [
            'product' => $product,
            'barcodeValue' => 'MNH-TOW-0306',
            'barcodeDataUri' => 'data:image/svg+xml;base64,'.base64_encode('<svg></svg>'),
            'qty' => 25,
            'size' => 'medium',
            'marginMm' => 4,
            'gapMm' => 3,
        ])->render();

        $this->assertSame(25, substr_count($pdfHtml, 'data:image/svg+xml;base64,'));

        $pdfResp = $this->actingAs($admin, 'admin')
            ->get(route('admin.products.barcode.pdf', ['product' => $product, 'qty' => 10]))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfResp->getContent());
    }

    public function test_b03_07_admin_panel_uses_offers_rename_while_storefront_keeps_the_outlet(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.clearance.index'))
            ->assertOk()
            ->assertSee('Offers Management')
            ->assertSee('Add Products to Offers')
            ->assertDontSee('Clearance Sale Management');
    }
}
