<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use App\Rules\PhoneNumber;
use App\Support\PhoneNumberNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class FormValidationAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_indian_phone_number_validation_and_normalization(): void
    {
        $this->assertSame('+919876543210', PhoneNumberNormalizer::normalize('9876543210', 'India'));
        $this->assertSame('+919876543210', PhoneNumberNormalizer::normalize('+91 98765-43210', 'India'));
        $this->assertSame('+919876543210', PhoneNumberNormalizer::normalize('919876543210', 'India'));
        $this->assertSame('+919876543210', PhoneNumberNormalizer::normalize('09876543210', 'India'));

        // Reject invalid Indian numbers (<10 digits, >10 digits, letters, invalid prefix)
        $this->assertNull(PhoneNumberNormalizer::normalize('987654321', 'India'));
        $this->assertNull(PhoneNumberNormalizer::normalize('98765432101', 'India'));
        $this->assertNull(PhoneNumberNormalizer::normalize('98765abc10', 'India'));
        $this->assertNull(PhoneNumberNormalizer::normalize('1234567890', 'India'));

        // International support
        $this->assertSame('+14155552671', PhoneNumberNormalizer::normalize('+1 415-555-2671', 'United States'));
        $this->assertNull(PhoneNumberNormalizer::normalize('123', 'United States'));

        $validator = Validator::make(['phone' => '98765abc10'], ['phone' => [new PhoneNumber('India')]]);
        $this->assertTrue($validator->fails());
    }

    public function test_customer_login_is_rate_limited_after_repeated_failures(): void
    {
        $customer = User::factory()->create([
            'email' => 'customer@example.com',
            'password' => Hash::make('SecretPass123!'),
            'role' => UserRole::Customer,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('customer.login.submit'), [
                'email' => $customer->email,
                'password' => 'WrongPass123!',
            ])->assertSessionHasErrors('email');
        }

        $response = $this->post(route('customer.login.submit'), [
            'email' => $customer->email,
            'password' => 'WrongPass123!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', (string) session('errors')->first('email'));
    }

    public function test_inquiry_rejects_empty_payload_and_normalizes_valid_indian_phone(): void
    {
        $this->postJson(route('inquiries.store'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'phone']);

        $this->postJson(route('inquiries.store'), [
            'name' => 'Asha',
            'phone' => '98765 43210',
            'type' => 'contact',
        ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('inquiries', [
            'name' => 'Asha',
            'phone' => '+919876543210',
        ]);
    }

    public function test_checkout_requires_billing_address_when_billing_same_is_false(): void
    {
        $product = Product::create([
            'name' => 'Test Linen Cushion',
            'slug' => 'test-linen-cushion',
            'category' => 'Sofa Decor',
            'category_slug' => 'sofa-decor',
            'price' => '₹999',
            'numeric_price' => 999,
            'in_stock' => true,
            'is_active' => true,
            'stock_quantity' => 10,
        ]);

        $response = $this->postJson(route('checkout.create-order'), [
            'items' => [['id' => $product->id, 'name' => $product->name, 'price' => 999, 'quantity' => 1]],
            'customer_name' => 'Priya Nair',
            'customer_email' => 'priya@example.com',
            'customer_phone' => '9876543210',
            'shipping_address_line1' => '12 MG Road',
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
            'shipping_country' => 'India',
            'shipping_pin_code' => '682001',
            'billing_same_as_shipping' => false,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['billing_address_line1', 'billing_city', 'billing_state', 'billing_pin_code']);
    }

    public function test_checkout_page_does_not_break_x_data_attribute_with_unescaped_quotes(): void
    {
        $this->get(route('checkout.index'))
            ->assertOk()
            ->assertDontSee('!["Andhra Pradesh"', false)
            ->assertSee('window.__checkoutIndianStates', false);
    }

    public function test_coupon_update_rejects_expires_at_before_starts_at(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $coupon = Coupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.coupons.update', $coupon), [
                'code' => 'SAVE10',
                'discount_type' => 'percentage',
                'discount_value' => 10,
                'starts_at' => '2026-12-20',
                'expires_at' => '2026-12-10',
            ])
            ->assertSessionHasErrors('expires_at');
    }

    public function test_product_upload_rejects_disguised_non_image_file(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $fakeImage = UploadedFile::fake()->createWithContent('shell.jpg', '<?php echo "malicious"; ?>');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.products.store'), [
                'name' => 'Malicious Upload Test',
                'numeric_price' => 500,
                'stock_quantity' => 5,
                'image_file' => $fakeImage,
            ])
            ->assertSessionHasErrors('image_file');
    }
}
