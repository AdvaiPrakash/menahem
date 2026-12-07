<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseAlterationBatch2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $this->actingAs($admin);
    }

    public function test_accounts_sales_and_purchase_ledgers_are_separate(): void
    {
        $vendor = Vendor::create([
            'name' => 'Kanchipuram Silk House',
            'phone' => '9876543210',
        ]);

        Purchase::create([
            'purchase_number' => 'PUR-20261207-ABCD',
            'vendor_id' => $vendor->id,
            'supplier_name' => $vendor->name,
            'supplier_phone' => $vendor->phone,
            'purchase_date' => '2026-12-07',
            'payment_method' => 'UPI',
            'payment_status' => 'partial',
            'subtotal' => 10000,
            'discount_amount' => 0,
            'taxable_amount' => 10000,
            'tax_amount' => 0,
            'total_amount' => 10000,
            'total_paid' => 6000,
            'balance_due' => 4000,
        ]);

        $this->get(route('admin.accounts.index'))->assertOk();

        $this->get(route('admin.accounts.purchases'))
            ->assertOk()
            ->assertSee('PUR-20261207-ABCD')
            ->assertSee('Kanchipuram Silk House')
            ->assertSee('4,000.00');

        $this->get(route('admin.accounts.purchases.export-excel'))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_quick_product_creation_assigns_unique_barcode_and_zero_stock(): void
    {
        $category = Category::create([
            'name' => 'Silk Sarees',
            'slug' => 'silk-sarees',
        ]);

        $response = $this->postJson(route('admin.purchases.quick-product'), [
            'name' => 'Banarasi Brocade Saree',
            'category_id' => $category->id,
            'cost_price' => 2500,
            'numeric_price' => 4200,
            'original_price' => 4999,
        ]);

        $response->assertCreated();
        $productData = $response->json('product');

        $product = Product::findOrFail($productData['id']);
        $this->assertSame(0, $product->stock_quantity);
        $this->assertFalse($product->in_stock);
        $this->assertNotEmpty($product->barcodeValue());
        $this->assertSame(0, StockMovement::where('product_id', $product->id)->count());
    }

    public function test_purchase_entry_supports_split_and_partial_payments_and_syncs_stock(): void
    {
        $product = Product::create([
            'name' => 'Tussar Saree',
            'slug' => 'tussar-saree',
            'category' => 'Sarees',
            'category_slug' => 'sarees',
            'price' => '₹3,000',
            'numeric_price' => 3000,
            'stock_quantity' => 5,
            'in_stock' => true,
        ]);

        // Split payment: Cash 2000 + UPI 3000 on total 8000 => Balance Due 3000 (partial)
        $response = $this->post(route('admin.purchases.store'), [
            'supplier_name' => 'Varanasi Weavers',
            'supplier_phone' => '9988776655',
            'vendor_gstin' => '09AAAAA0000A1Z5',
            'purchase_date' => '2026-12-07',
            'is_split_payment' => 1,
            'split_payments' => [
                ['method' => 'Cash', 'amount' => 2000],
                ['method' => 'UPI', 'amount' => 3000],
            ],
            'discount_amount' => 0,
            'tax_amount' => 0,
            'edited_total_amount' => 8000,
            'sync_stock' => 1,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => 2000],
            ],
        ]);

        $purchase = Purchase::firstOrFail();
        $response->assertRedirect(route('admin.purchases.show', $purchase));

        $this->assertSame('5000.00', number_format((float) $purchase->total_paid, 2, '.', ''));
        $this->assertSame('3000.00', number_format((float) $purchase->balance_due, 2, '.', ''));
        $this->assertSame('partial', $purchase->payment_status);
        $this->assertTrue($purchase->is_split_payment);
        $this->assertCount(2, $purchase->payments);

        $product->refresh();
        $this->assertSame(9, $product->stock_quantity);
        $this->assertSame(1, StockMovement::where('product_id', $product->id)->where('movement_type', 'restock')->count());

        // Settle remaining balance via additional payment
        $this->post(route('admin.purchases.payments.store', $purchase), [
            'payment_method' => 'Bank Transfer',
            'amount' => 3000,
            'paid_at' => '2026-12-07',
            'payment_reference' => 'NEFT123456',
        ])->assertRedirect(route('admin.purchases.show', $purchase));

        $purchase->refresh();
        $this->assertSame('8000.00', number_format((float) $purchase->total_paid, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $purchase->balance_due, 2, '.', ''));
        $this->assertSame('paid', $purchase->payment_status);
    }
}
