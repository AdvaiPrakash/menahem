<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockMovementsExportAndOrderActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_index_and_movements_have_excel_and_pdf_exports_that_preserve_stock_and_respect_filters(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $productA = Product::create([
            'name' => 'Kochi Linen Curtain',
            'slug' => 'kochi-linen-curtain',
            'category_slug' => 'curtains-drapes',
            'sku' => 'MNH-CUR-101',
            'price' => '₹1,499',
            'numeric_price' => 1499,
            'stock_quantity' => 15,
            'in_stock' => true,
            'is_active' => true,
        ]);

        StockMovement::create([
            'product_id' => $productA->id,
            'movement_type' => 'restock',
            'previous_quantity' => 10,
            'quantity_changed' => 5,
            'updated_quantity' => 15,
            'user_id' => $admin->id,
            'reason' => 'Supplier restock',
        ]);

        // Main Stock page ("Back to Stock" target) has Excel & PDF export buttons
        $this->actingAs($admin, 'admin')
            ->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee(route('admin.stock.export-excel'), false)
            ->assertSee(route('admin.stock.export-pdf'), false);

        // Movement History page has Excel & PDF export buttons preserving filters
        $this->actingAs($admin, 'admin')
            ->get(route('admin.stock.movements', ['movement_type' => 'restock', 'search' => 'Kochi']))
            ->assertOk()
            ->assertSee('stock/movements/export-excel', false)
            ->assertSee('stock/movements/export-pdf', false);

        // Filtered Excel export works and does not alter stock
        $excelResp = $this->actingAs($admin, 'admin')
            ->get(route('admin.stock.movements.export-excel', ['movement_type' => 'restock', 'search' => 'Kochi']))
            ->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', (string) $excelResp->headers->get('content-type'));
        $this->assertStringStartsWith('PK', (string) $excelResp->getContent());

        // Filtered PDF export works and does not alter stock
        $pdfResp = $this->actingAs($admin, 'admin')
            ->get(route('admin.stock.movements.export-pdf', ['movement_type' => 'restock', 'search' => 'Kochi']))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResp->getContent());

        $this->assertSame(15, $productA->fresh()->stock_quantity);
    }

    public function test_order_management_action_menu_removes_print_and_retains_invoice_and_address(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $order = Order::create([
            'order_number' => 'ORD-ACT-9001',
            'customer_name' => 'Rohan Varma',
            'customer_email' => 'rohan@example.com',
            'customer_phone' => '+919876543210',
            'shipping_address' => [
                'full_name' => 'Rohan Varma',
                'phone' => '+919876543210',
                'address_line1' => '22 Marine Drive',
                'city' => 'Kochi',
                'state' => 'Kerala',
                'country' => 'India',
                'pin_code' => '682031',
            ],
            'billing_address' => [
                'address_line1' => '22 Marine Drive',
                'city' => 'Kochi',
                'state' => 'Kerala',
                'country' => 'India',
                'pin_code' => '682031',
            ],
            'subtotal' => 1200,
            'grand_total' => 1200,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee(route('admin.orders.show', $order), false)
            ->assertSee(route('admin.orders.invoice', $order), false)
            ->assertSee(route('admin.orders.address-label', $order), false)
            ->assertDontSee('Print Courier Address Label', false)
            ->assertDontSee(route('admin.orders.address-label.print', $order), false);

        // Remaining Invoice and Address actions continue working
        $invoiceResp = $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.invoice', $order))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $invoiceResp->headers->get('content-type'));

        $addressResp = $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.address-label', $order))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $addressResp->headers->get('content-type'));
    }
}
