<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Coupon;
use App\Models\Influencer;
use App\Models\InternationalShippingRate;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\InfluencerCommissionService;
use App\Services\PincodeService;
use App\Services\ShippingCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3ShippingCouponsInfluencerTest extends TestCase
{
    use RefreshDatabase;

    public function test_domestic_km_toggle_and_international_shipping_rates(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        // Add UAE rate and block duplicate
        $this->actingAs($admin)->post(route('admin.settings.shipping.international.store'), [
            'country_code' => 'AE',
            'shipping_rate' => 800,
            'is_active' => '1',
        ])->assertRedirect(route('admin.settings.shipping'));

        $this->actingAs($admin)->post(route('admin.settings.shipping.international.store'), [
            'country_code' => 'AE',
            'shipping_rate' => 900,
        ])->assertSessionHasErrors('country_code');

        $rate = InternationalShippingRate::where('country_code', 'AE')->firstOrFail();
        $this->assertSame(800.0, $rate->shipping_rate);

        // Edit UAE rate
        $this->actingAs($admin)->put(route('admin.settings.shipping.international.update', $rate), [
            'shipping_rate' => 850,
            'is_active' => '1',
        ])->assertRedirect(route('admin.settings.shipping'));
        $this->assertSame(850.0, $rate->fresh()->shipping_rate);

        // Shipping calculation for UAE
        $shippingService = app(ShippingCalculationService::class);
        $uaeResult = $shippingService->calculateForAddress([
            'pincode' => '00000',
            'country' => 'United Arab Emirates',
        ]);
        $this->assertTrue($uaeResult['determined']);
        $this->assertSame(850.0, $uaeResult['shipping_fee']);

        // Unconfigured country must be blocked with exact message
        $frResult = $shippingService->calculateForAddress([
            'pincode' => '75001',
            'country' => 'France',
        ]);
        $this->assertFalse($frResult['determined']);
        $this->assertSame('Sorry, delivery is currently not available in your country.', $frResult['message']);

        // Ambiguous postal code without country must not assume a country
        $pincodeService = app(PincodeService::class);
        $ambiguous = $pincodeService->detectCountryByPostalCode('10001', null);
        $this->assertFalse($ambiguous['confident']);

        // Unambiguous UK postcode detected
        $uk = $pincodeService->detectCountryByPostalCode('SW1A 1AA', null);
        $this->assertTrue($uk['confident']);
        $this->assertSame('United Kingdom', $uk['country']);

        // Disable KM-based domestic shipping
        Setting::set('shipping_km_enabled', '0', 'shipping');
        $domesticDisabled = $shippingService->calculateForAddress([
            'pincode' => '400051',
            'country' => 'India',
        ]);
        $this->assertTrue($domesticDisabled['determined']);
        $this->assertSame(0.0, $domesticDisabled['shipping_fee']);
    }

    public function test_create_order_blocks_unconfigured_international_country(): void
    {
        $product = Product::create([
            'name' => 'Linen Cushion',
            'slug' => 'linen-cushion',
            'category' => 'Cushions',
            'category_slug' => 'cushions',
            'price' => '₹1,000',
            'numeric_price' => 1000,
            'stock_quantity' => 10,
            'in_stock' => true,
        ]);

        $resp = $this->postJson(route('checkout.create-order'), [
            'items' => [['id' => $product->id, 'name' => $product->name, 'price' => 1000, 'quantity' => 1]],
            'customer_name' => 'John Doe',
            'customer_email' => 'john@example.com',
            'customer_phone' => '+447700900077',
            'shipping_address_line1' => '10 Downing St',
            'shipping_city' => 'London',
            'shipping_state' => 'London',
            'shipping_country' => 'United Kingdom',
            'shipping_pin_code' => 'SW1A 2AA',
        ]);

        $resp->assertStatus(422)
            ->assertJson([
                'success' => false,
                'message' => 'Sorry, delivery is currently not available in your country.',
            ]);
    }

    public function test_conditional_offer_code_visibility_on_checkout(): void
    {
        // No coupons -> hidden
        $this->get(route('checkout.index'))
            ->assertOk()
            ->assertDontSee('Have an Offer Code?');

        // Inactive coupon -> still hidden
        $coupon = Coupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => false,
        ]);

        $this->get(route('checkout.index'))
            ->assertOk()
            ->assertDontSee('Have an Offer Code?');

        // Activate coupon -> visible
        $coupon->update(['is_active' => true]);

        $this->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('Have an Offer Code?');

        // Expired coupon -> hidden
        $coupon->update(['expires_at' => now()->subDay()]);
        $this->get(route('checkout.index'))
            ->assertOk()
            ->assertDontSee('Have an Offer Code?');
    }

    public function test_influencer_tracking_commissions_refund_adjustment_and_payments(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);

        $coupon = Coupon::create([
            'code' => 'RIYA10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('admin.influencers.store'), [
            'name' => 'Riya Kapoor',
            'contact_info' => '@riyakapoor',
            'coupon_id' => $coupon->id,
            'commission_type' => 'percentage',
            'commission_rate' => 10,
            'is_active' => '1',
        ])->assertRedirect(route('admin.influencers.index'));

        $influencer = Influencer::where('coupon_id', $coupon->id)->firstOrFail();

        // Customer 1 places 2 paid orders (same customer, 2 usages)
        $o1 = Order::create([
            'order_number' => 'ORD-INF-1',
            'customer_name' => 'Aditi',
            'customer_email' => 'aditi@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => ['city' => 'Mumbai', 'state' => 'Maharashtra', 'pin_code' => '400051'],
            'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code,
            'discount_amount' => 100,
            'subtotal' => 1000,
            'grand_total' => 1000,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);
        $o2 = Order::create([
            'order_number' => 'ORD-INF-2',
            'customer_name' => 'Aditi',
            'customer_email' => 'aditi@example.com',
            'customer_phone' => '9876543210',
            'shipping_address' => ['city' => 'Mumbai', 'state' => 'Maharashtra', 'pin_code' => '400051'],
            'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code,
            'discount_amount' => 200,
            'subtotal' => 2000,
            'grand_total' => 2000,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);
        // Customer 2 places 1 order that gets cancelled
        $o3 = Order::create([
            'order_number' => 'ORD-INF-3',
            'customer_name' => 'Rohan',
            'customer_email' => 'rohan@example.com',
            'customer_phone' => '9123456789',
            'shipping_address' => ['city' => 'Mumbai', 'state' => 'Maharashtra', 'pin_code' => '400051'],
            'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code,
            'discount_amount' => 150,
            'subtotal' => 1500,
            'grand_total' => 1500,
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);

        $svc = app(InfluencerCommissionService::class);
        // Calling syncOrderStatus twice must not duplicate commission
        $svc->syncOrderStatus($o1);
        $svc->syncOrderStatus($o1);
        $svc->syncOrderStatus($o2);
        $svc->syncOrderStatus($o3);

        // Cancel order 3
        $o3->update(['order_status' => 'cancelled']);
        $svc->syncOrderStatus($o3);
        $svc->syncOrderStatus($o3);

        $summary = $svc->getInfluencerSummary($influencer);
        $this->assertSame(2, $summary['unique_customers']);
        $this->assertSame(3, $summary['total_usage_count']);
        $this->assertSame(2, $summary['successful_orders']);
        $this->assertSame(3000.0, $summary['total_eligible_sales']);
        $this->assertSame(300.0, $summary['total_commission']);
        $this->assertSame(0.0, $summary['paid_commission']);
        $this->assertSame(300.0, $summary['pending_commission']);

        // Record commission payment of ₹120
        $this->actingAs($admin)->post(route('admin.influencers.payments.store', $influencer), [
            'amount' => 120,
            'payment_date' => '2026-12-08',
            'payment_method' => 'UPI',
            'transaction_reference' => 'UTR12345',
        ])->assertRedirect(route('admin.influencers.index'));

        $afterPay = $svc->getInfluencerSummary($influencer);
        $this->assertSame(120.0, $afterPay['paid_commission']);
        $this->assertSame(180.0, $afterPay['pending_commission']);
    }
}
