<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\CustomerSignupOtpMail;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\CustomerLead;
use App\Models\Product;
use App\Models\User;
use App\Models\Wishlist;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GuestEntryAuthAndAdminUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_entry_modal_asks_would_you_like_to_sign_in_without_auto_guest_mode(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertSee('Would you like to sign in?');
        $response->assertSee('Sign In');
        $response->assertSee('Create Account');
        $response->assertSee('Continue with Google');
        $response->assertSee('Continue as Guest');
        $response->assertDontSee("localStorage.getItem('menahem_guest_acknowledged')", false);
    }

    public function test_guest_session_start_and_end_clears_only_guest_data_and_preserves_registered_user_data(): void
    {
        $category = Category::create([
            'name' => 'Curtains',
            'slug' => 'curtains',
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'category_slug' => $category->slug,
            'name' => 'Linen Drape',
            'slug' => 'linen-drape',
            'price' => '₹1,499',
            'numeric_price' => 1499,
            'stock_quantity' => 10,
            'in_stock' => true,
            'is_active' => true,
        ]);

        $registeredUser = User::factory()->create([
            'role' => UserRole::Customer,
            'customer_type' => 'registered',
        ]);

        CartItem::create([
            'user_id' => $registeredUser->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        Wishlist::create([
            'user_id' => $registeredUser->id,
            'product_id' => $product->id,
        ]);

        // Start guest session and populate guest cart + wishlist
        $this->postJson(route('guest.start'))
            ->assertOk()
            ->assertJson(['success' => true, 'guest_mode' => true]);

        $guestToken = (string) session('guest_cart_token');
        $this->assertNotEmpty($guestToken);

        CartItem::create([
            'guest_token' => $guestToken,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        Wishlist::create([
            'guest_token' => $guestToken,
            'product_id' => $product->id,
        ]);

        // End guest session
        $this->postJson(route('guest.end'))
            ->assertOk()
            ->assertJson(['success' => true, 'guest_mode' => false])
            ->assertCookieExpired(CartService::GUEST_COOKIE_NAME);

        $this->assertFalse((bool) session('guest_mode', false));
        $this->assertDatabaseMissing('cart_items', ['guest_token' => $guestToken]);
        $this->assertDatabaseMissing('wishlists', ['guest_token' => $guestToken]);

        // Registered user's cart & wishlist remain intact
        $this->assertDatabaseHas('cart_items', ['user_id' => $registeredUser->id, 'product_id' => $product->id]);
        $this->assertDatabaseHas('wishlists', ['user_id' => $registeredUser->id, 'product_id' => $product->id]);
    }

    public function test_customer_can_sign_in_with_email_or_username_and_guest_mode_is_cleared(): void
    {
        $customer = User::factory()->create([
            'name' => 'Aditi Sharma',
            'email' => 'aditi@example.com',
            'password' => Hash::make('SecretPass123!'),
            'role' => UserRole::Customer,
            'customer_type' => 'registered',
        ]);

        // Sign in using username while guest_mode was active
        $response = $this->withSession(['guest_mode' => true])
            ->post(route('customer.login.submit'), [
                'email' => 'Aditi Sharma',
                'password' => 'SecretPass123!',
            ]);

        $response->assertRedirect(route('account.orders'));
        $this->assertAuthenticatedAs($customer, 'web');
        $this->assertFalse((bool) session('guest_mode', false));

        // Navbar shows first name and authenticated dropdown, not the guest dropdown
        $home = $this->get('/');
        $home->assertStatus(200);
        $home->assertSee('Aditi');
        $home->assertSee('aditi@example.com');
        $home->assertDontSee("guestMode ? 'Guest User'", false);
    }

    public function test_otp_registration_creates_account_only_after_verification_and_allows_future_login(): void
    {
        Mail::fake();

        $registerResponse = $this->post(route('customer.register.submit'), [
            'email' => 'priya.nair@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]);

        $registerResponse->assertRedirect(route('customer.register.verify'));
        $this->assertDatabaseMissing('users', ['email' => 'priya.nair@example.com']);

        // OTP verification screen must not auto-open the entry/signup modal on top of it
        $this->get(route('customer.register.verify'))
            ->assertStatus(200)
            ->assertSee('Verify Your Email')
            ->assertSee('const suppressAutoOpen = true;', false);

        $capturedOtp = null;
        Mail::assertSent(CustomerSignupOtpMail::class, function (CustomerSignupOtpMail $mail) use (&$capturedOtp) {
            $capturedOtp = $mail->otp;

            return true;
        });
        $this->assertNotNull($capturedOtp);

        // Wrong OTP is rejected and account still not created
        $this->post(route('customer.register.verify.submit'), ['otp' => '000000'])
            ->assertSessionHasErrors('otp');
        $this->assertDatabaseMissing('users', ['email' => 'priya.nair@example.com']);

        // Valid OTP creates user, lead, notification, and signs customer in
        $verifyResponse = $this->post(route('customer.register.verify.submit'), ['otp' => $capturedOtp]);
        $verifyResponse->assertRedirect(route('account.orders'));

        $createdUser = User::where('email', 'priya.nair@example.com')->first();
        $this->assertNotNull($createdUser);
        $this->assertNotNull($createdUser->email_verified_at);
        $this->assertAuthenticatedAs($createdUser, 'web');

        $this->assertDatabaseHas('customer_leads', [
            'email' => 'priya.nair@example.com',
            'user_id' => $createdUser->id,
            'customer_type' => 'registered',
        ]);
        $this->assertDatabaseHas('admin_notifications', [
            'event_name' => 'customer_registered',
            'subject_id' => $createdUser->id,
        ]);

        // Logout and sign back in with created credentials
        $this->post(route('customer.logout'))->assertRedirect(route('home'));
        $this->assertGuest('web');

        $this->post(route('customer.login.submit'), [
            'email' => 'priya.nair@example.com',
            'password' => 'StrongPass123!',
        ])->assertRedirect(route('account.orders'));

        $this->assertAuthenticatedAs($createdUser, 'web');
    }

    public function test_admin_can_view_registered_users_profile_and_reset_password_securely(): void
    {
        $admin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'admin@menahem.test',
            'role' => UserRole::Admin,
        ]);

        $editor = User::factory()->create([
            'name' => 'Content Editor',
            'email' => 'editor@menahem.test',
            'role' => UserRole::Editor,
        ]);

        $customer = User::factory()->create([
            'name' => 'Kavya Menon',
            'email' => 'kavya@example.com',
            'password' => Hash::make('OldSecret123!'),
            'role' => UserRole::Customer,
            'customer_type' => 'registered',
            'email_verified_at' => now(),
        ]);
        CustomerLead::create([
            'user_id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'customer_type' => 'registered',
        ]);

        // Editor cannot access customer users management
        $this->actingAs($editor, 'admin')
            ->get(route('admin.customers.index'))
            ->assertStatus(403);

        // Admin sees Users in sidebar, customer list, and profile page without exposing password hash
        $listResponse = $this->actingAs($admin, 'admin')->get(route('admin.customers.index'));
        $listResponse->assertStatus(200);
        $listResponse->assertSee('Users');
        $listResponse->assertSee('Kavya Menon');
        $listResponse->assertSee('kavya@example.com');
        $listResponse->assertDontSee('admin@menahem.test');

        $profileResponse = $this->actingAs($admin, 'admin')->get(route('admin.customers.show', $customer));
        $profileResponse->assertStatus(200);
        $profileResponse->assertSee('User Profile Details');
        $profileResponse->assertSee('Kavya Menon');
        $profileResponse->assertDontSee($customer->password);

        // Admin resets customer password
        $this->actingAs($admin, 'admin')
            ->put(route('admin.customers.password', $customer), [
                'password' => 'NewResetPass123!',
                'password_confirmation' => 'NewResetPass123!',
            ])
            ->assertRedirect(route('admin.customers.show', $customer));

        $customer->refresh();
        $this->assertTrue(Hash::check('NewResetPass123!', $customer->password));
        $this->assertDatabaseHas('admin_notifications', [
            'event_name' => 'customer_password_reset',
            'subject_id' => $customer->id,
        ]);
    }
}
