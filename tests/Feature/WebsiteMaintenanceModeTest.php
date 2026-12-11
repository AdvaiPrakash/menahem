<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteMaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sidebar_displays_website_management_section_and_maintenance_link(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSee('Website Management');
        $response->assertSee('Maintenance Mode');
        $response->assertSee(route('admin.website.maintenance'));
    }

    public function test_non_admin_staff_cannot_access_maintenance_management_page(): void
    {
        $editor = User::factory()->create([
            'role' => UserRole::Editor,
        ]);

        $this->actingAs($editor, 'admin')
            ->get(route('admin.website.maintenance'))
            ->assertForbidden();
    }

    public function test_maintenance_mode_blocks_customer_storefront_but_keeps_admin_accessible(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        // Storefront is live initially
        $this->get(route('home'))->assertOk();

        // Admin enables maintenance mode using quick toggle
        $this->actingAs($admin, 'admin')
            ->post(route('admin.website.maintenance.update'), [
                'toggle_only' => '1',
            ])
            ->assertRedirect(route('admin.website.maintenance'));

        $this->assertSame('1', Setting::get('maintenance_mode'));

        // Customer-facing routes return 503 with maintenance page
        $homeResponse = $this->get(route('home'));
        $homeResponse->assertStatus(503);
        $homeResponse->assertSee('Scheduled Maintenance');
        $homeResponse->assertSee('We’ll Be Back Shortly');

        $this->get(route('products.index'))->assertStatus(503);
        $this->get(route('cart.index'))->assertStatus(503);
        $this->get(route('customer.login'))->assertStatus(503);

        // JSON storefront request returns 503 JSON
        $this->getJson(route('products.search', ['q' => 'curtain']))
            ->assertStatus(503)
            ->assertJson(['maintenance' => true]);

        // Admin routes remain accessible
        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.website.maintenance'))
            ->assertOk()
            ->assertSee('MAINTENANCE MODE ACTIVE');

        // Health endpoint remains accessible
        $this->get('/up')->assertOk();

        // Admin customizes maintenance page copy
        $this->actingAs($admin, 'admin')
            ->post(route('admin.website.maintenance.update'), [
                'maintenance_mode' => '1',
                'maintenance_title' => 'Upgrading Our Storefront',
                'maintenance_message' => 'We are adding new seasonal collections. Please check back soon.',
                'maintenance_expected_at' => 'Expected back at 8:00 PM IST',
            ])
            ->assertRedirect(route('admin.website.maintenance'));

        $customResponse = $this->get(route('home'));
        $customResponse->assertStatus(503);
        $customResponse->assertSee('Upgrading Our Storefront');
        $customResponse->assertSee('We are adding new seasonal collections. Please check back soon.');
        $customResponse->assertSee('Expected back at 8:00 PM IST');

        // Admin disables maintenance mode
        $this->actingAs($admin, 'admin')
            ->post(route('admin.website.maintenance.update'), [
                'toggle_only' => '1',
            ])
            ->assertRedirect(route('admin.website.maintenance'));

        $this->assertSame('0', Setting::get('maintenance_mode'));
        $this->get(route('home'))->assertOk();
    }

    public function test_admin_login_remains_accessible_for_guests_during_maintenance_mode(): void
    {
        Setting::set('maintenance_mode', '1', 'website');

        $this->get(route('admin.login'))->assertOk();
        $this->get(route('home'))->assertStatus(503);
    }

    public function test_admin_can_preview_maintenance_page(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.website.maintenance.preview'));

        $response->assertOk();
        $response->assertSee('Admin Preview Mode');
        $response->assertSee('Scheduled Maintenance');
    }
}
