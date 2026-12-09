<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\CustomerLead;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminManualBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_manual_billing_button_and_hides_invoice_management(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertStatus(200);
        $response->assertSee('Manual Billing');
        $response->assertSee(route('admin.billing.create'));
        $response->assertDontSee('Invoice Management');
        $response->assertDontSee('View All Invoices');
    }

    public function test_admin_can_open_manual_billing_create_page(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        Product::create([
            'name' => 'Handloom Cotton Curtain',
            'slug' => 'handloom-cotton-curtain-view',
            'category' => 'Curtains',
            'category_slug' => 'curtains',
            'price' => '₹1,500',
            'numeric_price' => 1500,
            'gst_rate' => 12.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.billing.create'))
            ->assertOk()
            ->assertSee('Manual Billing')
            ->assertSee('Handloom Cotton Curtain');

        Schema::dropIfExists('clearance_items');

        $this->actingAs($admin)
            ->get(route('admin.billing.create'))
            ->assertOk()
            ->assertSee('Handloom Cotton Curtain');
    }

    public function test_viewer_cannot_access_manual_billing(): void
    {
        $viewer = User::factory()->create(['role' => UserRole::Viewer]);

        $this->actingAs($viewer)
            ->get(route('admin.billing.create'))
            ->assertStatus(403);

        $this->actingAs($viewer)
            ->post(route('admin.billing.store'), [])
            ->assertStatus(403);
    }

    public function test_admin_can_create_manual_bill_deduct_stock_and_generate_invoice(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $product = Product::create([
            'name' => 'Handloom Cotton Curtain',
            'slug' => 'handloom-cotton-curtain',
            'category' => 'Curtains',
            'category_slug' => 'curtains',
            'price' => 1500.00,
            'gst_rate' => 12.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.billing.store'), [
            'customer_name' => 'Rohan Verma',
            'customer_phone' => '+919820099887',
            'customer_email' => 'rohan@example.com',
            'shipping_state' => 'Maharashtra',
            'shipping_city' => 'Mumbai',
            'payment_method' => 'UPI',
            'payment_reference' => 'UTR123456789',
            'discount_amount' => 100,
            'shipping_fee' => 0,
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 1500,
                    'custom_size' => '7ft',
                ],
            ],
        ]);

        $response->assertSessionHasNoErrors();

        $order = Order::latest('id')->first();
        $this->assertNotNull($order);

        $response->assertRedirect(route('admin.orders.show', $order));
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('confirmed', $order->order_status);
        $this->assertSame('UPI', $order->payment_method);
        $this->assertSame('UTR123456789', $order->razorpay_payment_id);
        $this->assertSame(8, $product->fresh()->stock_quantity);

        $this->assertDatabaseHas('invoices', ['order_id' => $order->id]);
        $this->assertSame(1, Invoice::where('order_id', $order->id)->count());
        $this->assertDatabaseHas('customer_leads', ['email' => 'rohan@example.com']);
    }

    public function test_manual_billing_validates_stock_before_creating_order(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $product = Product::create([
            'name' => 'Limited Edition Cushion',
            'slug' => 'limited-edition-cushion',
            'category' => 'Cushions',
            'category_slug' => 'cushions',
            'price' => 800.00,
            'gst_rate' => 12.00,
            'stock_quantity' => 1,
            'in_stock' => true,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.billing.store'), [
            'customer_name' => 'Anita Desai',
            'customer_phone' => '+919811199222',
            'shipping_state' => 'Maharashtra',
            'payment_method' => 'Cash',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 5,
                    'unit_price' => 800,
                ],
            ],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertSame(0, Order::count());
        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertSame(0, CustomerLead::count());
    }

    public function test_manual_billing_uses_gst_inclusive_5_percent_auto_discount_and_split_payment(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $product = Product::create([
            'name' => 'Waffle Cotton Throw',
            'slug' => 'waffle-cotton-throw',
            'category' => 'Throws',
            'category_slug' => 'throws',
            'price' => '₹1,000',
            'numeric_price' => 1000,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        // UI removes GSTIN, State, City, Bill Notes and includes Split Payment + Final Payable in bottom sticky bar
        $page = $this->actingAs($admin)->get(route('admin.billing.create'))->assertOk();
        $page->assertDontSee('Customer GSTIN');
        $page->assertDontSee('Bill Notes');
        $page->assertSee('Split Payment');
        $page->assertSee('Remaining Balance');
        $page->assertSee('Final Payable (₹)');
        $page->assertSee('Generate Bill');

        // Rejects edited_final_amount exceeding original subtotal
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'customer_name' => 'Meera Nair',
            'customer_phone' => '+919820012345',
            'payment_method' => 'Cash',
            'edited_final_amount' => 1200,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
            ],
        ])->assertSessionHasErrors('edited_final_amount');

        // Rejects mismatched split payment total
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'customer_name' => 'Meera Nair',
            'customer_phone' => '+919820012345',
            'is_split_payment' => '1',
            'edited_final_amount' => 900,
            'split_payments' => [
                ['method' => 'UPI', 'amount' => 500],
                ['method' => 'Cash', 'amount' => 300],
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
            ],
        ])->assertSessionHasErrors('split_payments');

        // Rejects duplicate split payment methods
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'customer_name' => 'Meera Nair',
            'customer_phone' => '+919820012345',
            'is_split_payment' => '1',
            'edited_final_amount' => 900,
            'split_payments' => [
                ['method' => 'UPI', 'amount' => 500],
                ['method' => 'UPI', 'amount' => 400],
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
            ],
        ])->assertSessionHasErrors('split_payments');

        // Valid split payment + auto-calculated discount (1000 -> 900 => discount 100)
        $res = $this->actingAs($admin)->post(route('admin.billing.store'), [
            'customer_name' => 'Meera Nair',
            'customer_phone' => '+919820012345',
            'shipping_address_line1' => '14 Pali Hill, Bandra',
            'is_split_payment' => '1',
            'edited_final_amount' => 900,
            'split_payments' => [
                ['method' => 'UPI', 'amount' => 500],
                ['method' => 'Cash', 'amount' => 400],
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
            ],
        ]);

        $res->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();

        $this->assertEquals(1000.0, $order->subtotal);
        $this->assertEquals(100.0, $order->discount_amount);
        $this->assertEquals(857.14, $order->taxable_amount);
        $this->assertEquals(21.43, $order->cgst_amount);
        $this->assertEquals(21.43, $order->sgst_amount);
        $this->assertEquals(0.0, $order->igst_amount);
        $this->assertEquals(0.0, $order->gateway_fee);
        $this->assertEquals(900.0, $order->grand_total);
        $this->assertSame('Split (UPI + Cash)', $order->payment_method);
        $this->assertSame([
            ['method' => 'UPI', 'amount' => 500],
            ['method' => 'Cash', 'amount' => 400],
        ], $order->payment_details);
    }

    public function test_conditional_split_payment_breakdown_in_walk_in_and_normal_invoices(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = Product::create([
            'name' => 'Split Test Cushion',
            'slug' => 'split-test-cushion',
            'category' => 'Cushions',
            'category_slug' => 'cushions',
            'price' => '₹1,000',
            'numeric_price' => 1000,
            'gst_rate' => 5.00,
            'stock_quantity' => 50,
            'in_stock' => true,
        ]);

        // 1-3: Single payment methods (Cash, UPI/QR Code, Card) -> NO Split Payment Breakdown
        foreach (['Cash', 'UPI', 'Card'] as $idx => $singleMethod) {
            $this->actingAs($admin)->post(route('admin.billing.store'), [
                'billing_mode' => 'walk_in',
                'customer_name' => "WalkIn {$singleMethod}",
                'customer_phone' => '987654321'.$idx,
                'is_split_payment' => '0',
                'payment_method' => $singleMethod,
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
                ],
            ])->assertRedirect();

            $order = Order::latest('id')->with('invoice', 'items')->firstOrFail();
            $this->assertSame([], $order->splitPaymentBreakdown());

            $pdfHtml = view('invoices.pdf', [
                'invoice' => $order->invoice,
                'order' => $order,
                'items' => $order->items,
            ])->render();
            $this->assertStringNotContainsString('Split Payment Breakdown', $pdfHtml);

            $this->get(route('invoices.download.token', $order->invoice->pdf_token))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        }

        // 4: Cash + UPI (2 methods) -> shows only Cash & UPI
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'billing_mode' => 'walk_in',
            'customer_name' => 'WalkIn Two Split',
            'customer_phone' => '9876543214',
            'is_split_payment' => '1',
            'split_payments' => [
                ['method' => 'Cash', 'amount' => 600],
                ['method' => 'UPI', 'amount' => 400],
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
            ],
        ])->assertRedirect();

        $twoSplitOrder = Order::latest('id')->with('invoice', 'items')->firstOrFail();
        $this->assertCount(2, $twoSplitOrder->splitPaymentBreakdown());
        $twoSplitHtml = view('invoices.pdf', [
            'invoice' => $twoSplitOrder->invoice,
            'order' => $twoSplitOrder,
            'items' => $twoSplitOrder->items,
        ])->render();
        $this->assertStringContainsString('Split Payment Breakdown:', $twoSplitHtml);
        $this->assertStringContainsString('Cash:', $twoSplitHtml);
        $this->assertStringContainsString('600.00', $twoSplitHtml);
        $this->assertStringContainsString('UPI:', $twoSplitHtml);
        $this->assertStringContainsString('400.00', $twoSplitHtml);
        $this->assertStringNotContainsString('Card:', $twoSplitHtml);

        // 5: Cash + UPI + Card (3 methods) -> shows all three
        $this->actingAs($admin)->post(route('admin.billing.store'), [
            'billing_mode' => 'walk_in',
            'customer_name' => 'WalkIn Three Split',
            'customer_phone' => '9876543215',
            'is_split_payment' => '1',
            'split_payments' => [
                ['method' => 'Cash', 'amount' => 500],
                ['method' => 'UPI', 'amount' => 300],
                ['method' => 'Card', 'amount' => 200],
            ],
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 1000],
            ],
        ])->assertRedirect();

        $threeSplitOrder = Order::latest('id')->with('invoice', 'items')->firstOrFail();
        $this->assertCount(3, $threeSplitOrder->splitPaymentBreakdown());
        $threeSplitHtml = view('invoices.pdf', [
            'invoice' => $threeSplitOrder->invoice,
            'order' => $threeSplitOrder,
            'items' => $threeSplitOrder->items,
        ])->render();
        $this->assertStringContainsString('Split Payment Breakdown:', $threeSplitHtml);
        $this->assertStringContainsString('500.00', $threeSplitHtml);
        $this->assertStringContainsString('300.00', $threeSplitHtml);
        $this->assertStringContainsString('200.00', $threeSplitHtml);

        // 6: Cash + Card with UPI = 0.00 -> hides UPI row; and single non-zero + zero rows -> hides entire breakdown
        $threeSplitOrder->update([
            'payment_details' => [
                ['method' => 'Cash', 'amount' => 700],
                ['method' => 'UPI', 'amount' => 0],
                ['method' => 'Card', 'amount' => 300],
            ],
        ]);
        $filteredHtml = view('invoices.pdf', [
            'invoice' => $threeSplitOrder->invoice,
            'order' => $threeSplitOrder->fresh(['invoice', 'items']),
            'items' => $threeSplitOrder->items,
        ])->render();
        $this->assertStringContainsString('Split Payment Breakdown:', $filteredHtml);
        $this->assertStringContainsString('Cash:', $filteredHtml);
        $this->assertStringContainsString('Card:', $filteredHtml);
        $this->assertStringNotContainsString('UPI:', $filteredHtml);
        $this->assertStringNotContainsString('&#8377;0.00', $filteredHtml);

        $threeSplitOrder->update([
            'payment_details' => [
                ['method' => 'Cash', 'amount' => 1000],
                ['method' => 'UPI', 'amount' => 0],
                ['method' => 'Card', 'amount' => 0],
            ],
        ]);
        $singlePositiveHtml = view('invoices.pdf', [
            'invoice' => $threeSplitOrder->invoice,
            'order' => $threeSplitOrder->fresh(['invoice', 'items']),
            'items' => $threeSplitOrder->items,
        ])->render();
        $this->assertStringNotContainsString('Split Payment Breakdown', $singlePositiveHtml);

        // 7: Normal online Razorpay invoice with associative payment_details -> NO Split Payment Breakdown
        $threeSplitOrder->update([
            'billing_type' => 'website',
            'payment_method' => 'Razorpay',
            'payment_details' => ['method' => 'upi', 'vpa' => 'customer@upi'],
        ]);
        $razorpayHtml = view('invoices.pdf', [
            'invoice' => $threeSplitOrder->invoice,
            'order' => $threeSplitOrder->fresh(['invoice', 'items']),
            'items' => $threeSplitOrder->items,
        ])->render();
        $this->assertStringNotContainsString('Split Payment Breakdown', $razorpayHtml);
    }
}
