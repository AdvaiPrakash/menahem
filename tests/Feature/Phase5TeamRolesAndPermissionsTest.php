<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase5TeamRolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_and_roles_excludes_customers_and_supports_staff_roles(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin, 'name' => 'Root Admin']);
        $customer = User::factory()->create(['role' => UserRole::Customer, 'name' => 'Normal Customer', 'email' => 'cust@example.com']);

        // Team & Roles index must NOT show customer accounts
        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee('Root Admin')
            ->assertDontSee('Normal Customer')
            ->assertDontSee('cust@example.com');

        // Cannot assign Customer role via Team & Roles
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Bad Role User',
            'email' => 'badrole@example.com',
            'password' => 'password123',
            'role' => 'customer',
        ])->assertSessionHasErrors('role');

        // Create Accounts staff
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Priya Accounts',
            'email' => 'priya.acc@example.com',
            'password' => 'password123',
            'role' => UserRole::Accounts->value,
        ])->assertRedirect(route('admin.users.index'));

        // Create Sales staff
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Rahul Sales',
            'email' => 'rahul.sales@example.com',
            'password' => 'password123',
            'role' => UserRole::Sales->value,
        ])->assertRedirect(route('admin.users.index'));

        $accountsUser = User::where('email', 'priya.acc@example.com')->firstOrFail();
        $salesUser = User::where('email', 'rahul.sales@example.com')->firstOrFail();

        $this->assertSame(UserRole::Accounts, $accountsUser->role);
        $this->assertSame(UserRole::Sales, $salesUser->role);

        // Update role from Sales to Accounts
        $this->actingAs($admin)->put(route('admin.users.update', $salesUser), [
            'name' => 'Rahul Sales',
            'email' => 'rahul.sales@example.com',
            'role' => UserRole::Accounts->value,
        ])->assertRedirect(route('admin.users.index'));
        $this->assertSame(UserRole::Accounts, $salesUser->fresh()->role);
    }

    public function test_accounts_and_sales_roles_enforce_backend_route_permissions(): void
    {
        $accounts = User::factory()->create(['role' => UserRole::Accounts]);
        $sales = User::factory()->create(['role' => UserRole::Sales]);

        // Accounts role allowed routes
        $this->actingAs($accounts)->get(route('admin.accounts.index'))->assertOk();
        $this->actingAs($accounts)->get(route('admin.accounts.purchases'))->assertOk();
        $this->actingAs($accounts)->get(route('admin.accounts.razorpay-charges'))->assertOk();
        $this->actingAs($accounts)->get(route('admin.purchases.index'))->assertOk();
        $this->actingAs($accounts)->get(route('admin.billing.create'))->assertOk();

        // Accounts role blocked routes
        $this->actingAs($accounts)->get(route('admin.products.index'))->assertStatus(403);
        $this->actingAs($accounts)->get(route('admin.users.index'))->assertStatus(403);
        $this->actingAs($accounts)->get(route('admin.settings.shipping'))->assertStatus(403);
        $this->actingAs($accounts)->get(route('admin.orders.index'))->assertStatus(403);

        // Sales role allowed routes
        $this->actingAs($sales)->get(route('admin.orders.index'))->assertOk();
        $this->actingAs($sales)->get(route('admin.billing.create'))->assertOk();
        $this->actingAs($sales)->get(route('admin.leads.index'))->assertOk();
        $this->actingAs($sales)->get(route('admin.inquiries.index'))->assertOk();

        // Sales role blocked routes
        $this->actingAs($sales)->get(route('admin.accounts.index'))->assertStatus(403);
        $this->actingAs($sales)->get(route('admin.accounts.razorpay-charges'))->assertStatus(403);
        $this->actingAs($sales)->get(route('admin.purchases.index'))->assertStatus(403);
        $this->actingAs($sales)->get(route('admin.users.index'))->assertStatus(403);
        $this->actingAs($sales)->get(route('admin.settings.shipping'))->assertStatus(403);
        $this->actingAs($sales)->get(route('admin.products.index'))->assertStatus(403);
    }
}
