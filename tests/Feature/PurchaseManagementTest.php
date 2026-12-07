<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vendor;
use App\Services\QrCodeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_record_purchase_and_stock_is_automatically_added(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Kanchipuram Silk Saree',
            'slug' => 'kanchipuram-silk-saree',
            'sku' => 'KSS-001',
            'category' => 'Sarees',
            'price' => '₹4,500',
            'numeric_price' => 4500,
            'stock_quantity' => 20,
            'in_stock' => true,
        ]);

        $token = (string) Str::uuid();

        $response = $this->actingAs($admin)->post(route('admin.purchases.store'), [
            'submission_token' => $token,
            'vendor_name' => 'Lakshmi Silks',
            'vendor_gst' => '27ABCDE1234F1Z5',
            'vendor_phone' => '9876543210',
            'vendor_address' => '12 Weaver Street, Kanchipuram',
            'purchase_date' => '2026-12-07',
            'payment_method' => 'Cash',
            'amount_paid' => 50000,
            'items' => [
                [
                    'product_id' => $product->id,
                    'product_details' => 'Maroon Gold Zari Border',
                    'cost_price' => 1500,
                    'quantity' => 50,
                ],
            ],
        ]);

        $purchase = Purchase::first();
        $this->assertNotNull($purchase);
        $response->assertRedirect(route('admin.purchases.show', $purchase));

        $this->assertSame(75000.0, (float) $purchase->total_amount);
        $this->assertSame(50000.0, (float) $purchase->amount_paid);
        $this->assertSame(25000.0, (float) $purchase->balance_amount);

        // Stock updated from 20 to 70, selling price untouched
        $product->refresh();
        $this->assertSame(70, $product->stock_quantity);
        $this->assertSame(4500, $product->numeric_price);
        $this->assertNotEmpty($product->unique_code);

        // Stock movement recorded
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'purchase_id' => $purchase->id,
            'movement_type' => 'purchase',
            'previous_quantity' => 20,
            'quantity_changed' => 50,
            'updated_quantity' => 70,
        ]);

        // 50 unique physical unit IDs generated
        $this->assertSame(50, ProductUnit::where('purchase_id', $purchase->id)->count());

        // Resubmitting same token does not duplicate purchase or stock
        $this->actingAs($admin)->post(route('admin.purchases.store'), [
            'submission_token' => $token,
            'vendor_name' => 'Lakshmi Silks',
            'purchase_date' => '2026-12-07',
            'payment_method' => 'Cash',
            'amount_paid' => 50000,
            'items' => [
                [
                    'product_id' => $product->id,
                    'cost_price' => 1500,
                    'quantity' => 50,
                ],
            ],
        ]);

        $this->assertSame(1, Purchase::count());
        $this->assertSame(70, $product->fresh()->stock_quantity);
    }

    public function test_editing_purchase_applies_only_quantity_delta_to_stock(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $vendor = Vendor::create(['name' => 'Meera Handlooms', 'phone' => '9988776655']);
        $product = Product::create([
            'name' => 'Banarasi Dupatta',
            'slug' => 'banarasi-dupatta',
            'sku' => 'BD-002',
            'category' => 'Dupattas',
            'price' => '₹2,000',
            'numeric_price' => 2000,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.purchases.store'), [
            'submission_token' => (string) Str::uuid(),
            'vendor_id' => $vendor->id,
            'vendor_name' => $vendor->name,
            'purchase_date' => '2026-12-07',
            'payment_method' => 'UPI',
            'amount_paid' => 8000,
            'items' => [
                [
                    'product_id' => $product->id,
                    'cost_price' => 800,
                    'quantity' => 10,
                ],
            ],
        ]);

        $purchase = Purchase::firstOrFail();
        $this->assertSame(20, $product->fresh()->stock_quantity);

        // Edit quantity from 10 to 15 (delta = +5)
        $this->actingAs($admin)->put(route('admin.purchases.update', $purchase), [
            'vendor_id' => $vendor->id,
            'vendor_name' => $vendor->name,
            'purchase_date' => '2026-12-07',
            'payment_method' => 'UPI',
            'amount_paid' => 12000,
            'items' => [
                [
                    'product_id' => $product->id,
                    'cost_price' => 800,
                    'quantity' => 15,
                ],
            ],
        ])->assertRedirect(route('admin.purchases.show', $purchase));

        $this->assertSame(25, $product->fresh()->stock_quantity);
        $this->assertSame(15, ProductUnit::where('purchase_id', $purchase->id)->count());
        $this->assertSame(1, StockMovement::where('purchase_id', $purchase->id)->where('movement_type', 'purchase_edit')->count());
    }

    public function test_qr_code_svg_generation_and_resolution_work(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Chanderi Saree',
            'slug' => 'chanderi-saree',
            'sku' => 'CS-003',
            'category' => 'Sarees',
            'price' => '₹3,200',
            'numeric_price' => 3200,
            'stock_quantity' => 5,
            'in_stock' => true,
        ]);

        $svg = app(QrCodeService::class)->svg(route('admin.qr.resolve', ['code' => $product->unique_code]));
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('<path', $svg);

        $this->actingAs($admin)
            ->get(route('admin.qr.resolve', ['code' => $product->unique_code]))
            ->assertOk()
            ->assertSee($product->name)
            ->assertSee($product->unique_code);
    }
}
