<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AccountTransaction;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockPurchaseAndAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function createProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Kanchipuram Silk Saree',
            'slug' => 'kanchipuram-silk-saree-'.uniqid(),
            'sku' => 'KSS-'.rand(1000, 9999),
            'category' => 'Silk Sarees',
            'category_slug' => 'silk-sarees',
            'price' => '₹5,000',
            'numeric_price' => 5000,
            'cost_price' => 0,
            'gst_rate' => 5.00,
            'stock_quantity' => 10,
            'opening_stock' => 10,
            'in_stock' => true,
        ], $overrides));
    }

    public function test_purchase_creation_updates_stock_cost_movements_expenses_and_balanced_ledger(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $p1 = $this->createProduct(['name' => 'Saree Alpha', 'stock_quantity' => 10, 'cost_price' => 0]);
        $p2 = $this->createProduct(['name' => 'Saree Beta', 'stock_quantity' => 5, 'cost_price' => 1000]);

        $response = $this->actingAs($admin)->post(route('admin.purchases.store'), [
            'reference_number' => 'PUR-TEST-001',
            'purchase_date' => now()->toDateString(),
            'supplier_name' => 'Weavers Guild',
            'payment_method' => 'Bank Transfer',
            'additional_expenses' => 500,
            'additional_expense_notes' => 'Transport & packaging',
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 10, 'unit_price' => 2000],
                ['product_id' => $p2->id, 'quantity' => 5, 'unit_price' => 1600],
            ],
        ]);

        $purchase = Purchase::where('reference_number', 'PUR-TEST-001')->firstOrFail();
        $response->assertRedirect(route('admin.purchases.show', $purchase));

        $this->assertSame(28000.0, (float) $purchase->subtotal);
        $this->assertSame(500.0, (float) $purchase->additional_expenses);
        $this->assertSame(28500.0, (float) $purchase->total_amount);

        // Stock & weighted average cost updated
        $p1->refresh();
        $p2->refresh();
        $this->assertSame(20, $p1->stock_quantity);
        $this->assertSame(2000.0, (float) $p1->cost_price);

        $this->assertSame(10, $p2->stock_quantity);
        // Weighted avg: (5*1000 + 5*1600) / 10 = 1300
        $this->assertSame(1300.0, (float) $p2->cost_price);

        // Stock movements recorded
        $this->assertSame(2, StockMovement::where('purchase_id', $purchase->id)->where('movement_type', 'purchase')->count());

        // Exactly one expense record linked to purchase
        $this->assertSame(1, Expense::where('purchase_id', $purchase->id)->count());
        $expense = Expense::where('purchase_id', $purchase->id)->firstOrFail();
        $this->assertSame(28500.0, (float) $expense->amount);
        $this->assertSame('inventory_purchase', $expense->expense_type);

        // Balanced Debit & Credit ledger entries
        $debits = (float) AccountTransaction::where('source_id', $purchase->id)->sum('debit_amount');
        $credits = (float) AccountTransaction::where('source_id', $purchase->id)->sum('credit_amount');
        $this->assertSame(28500.0, $debits);
        $this->assertSame(28500.0, $credits);
    }

    public function test_purchase_edit_reconciles_stock_delta_and_prevents_duplicate_expenses(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $p1 = $this->createProduct(['name' => 'Edit Saree', 'stock_quantity' => 10, 'cost_price' => 1000]);

        $this->actingAs($admin)->post(route('admin.purchases.store'), [
            'reference_number' => 'PUR-EDIT-001',
            'purchase_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'additional_expenses' => 200,
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 10, 'unit_price' => 1500],
            ],
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::where('reference_number', 'PUR-EDIT-001')->firstOrFail();
        $this->assertSame(20, $p1->fresh()->stock_quantity);

        // Edit purchase: change quantity from 10 to 6, unit price to 1400, additional expenses to 100
        $this->actingAs($admin)->put(route('admin.purchases.update', $purchase), [
            'purchase_date' => now()->toDateString(),
            'payment_method' => 'Cash',
            'additional_expenses' => 100,
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 6, 'unit_price' => 1400],
            ],
        ])->assertRedirect(route('admin.purchases.show', $purchase));

        $purchase->refresh();
        $this->assertSame(8400.0, (float) $purchase->subtotal);
        $this->assertSame(8500.0, (float) $purchase->total_amount);

        // Stock delta: 20 + (6 - 10) = 16
        $this->assertSame(16, $p1->fresh()->stock_quantity);

        // Still only 1 expense record (updated, not duplicated)
        $this->assertSame(1, Expense::where('purchase_id', $purchase->id)->count());
        $this->assertSame(8500.0, (float) Expense::where('purchase_id', $purchase->id)->firstOrFail()->amount);

        // Net ledger balance for this purchase: debits == credits, and net Inventory Asset debit == 8400
        $totalDebits = (float) AccountTransaction::where('source_id', $purchase->id)->sum('debit_amount');
        $totalCredits = (float) AccountTransaction::where('source_id', $purchase->id)->sum('credit_amount');
        $this->assertSame($totalDebits, $totalCredits);

        $netInventoryAsset = (float) AccountTransaction::where('source_id', $purchase->id)
            ->where('account_name', 'Inventory / Stock Asset')
            ->selectRaw('SUM(debit_amount) - SUM(credit_amount) as net')
            ->value('net');
        $this->assertSame(8400.0, $netInventoryAsset);
    }

    public function test_purchase_cancellation_reverses_stock_and_accounts(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $p1 = $this->createProduct(['stock_quantity' => 5, 'cost_price' => 1000]);

        $this->actingAs($admin)->post(route('admin.purchases.store'), [
            'reference_number' => 'PUR-CAN-001',
            'purchase_date' => now()->toDateString(),
            'payment_method' => 'Credit / Payable',
            'additional_expenses' => 0,
            'items' => [
                ['product_id' => $p1->id, 'quantity' => 5, 'unit_price' => 1200],
            ],
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::where('reference_number', 'PUR-CAN-001')->firstOrFail();
        $this->assertSame(10, $p1->fresh()->stock_quantity);

        $this->actingAs($admin)->post(route('admin.purchases.cancel', $purchase), [
            'cancellation_reason' => 'Returned defective batch to supplier',
        ])->assertRedirect(route('admin.purchases.show', $purchase));

        $this->assertSame('cancelled', $purchase->fresh()->status);
        $this->assertSame(5, $p1->fresh()->stock_quantity);
        $this->assertSame('voided', $purchase->fresh()->expense->status);

        $netPayable = (float) AccountTransaction::where('source_id', $purchase->id)
            ->where('account_name', 'Accounts Payable')
            ->selectRaw('SUM(credit_amount) - SUM(debit_amount) as net')
            ->value('net');
        $this->assertSame(0.0, $netPayable);
    }

    public function test_damaged_stock_adjustment_records_movement_loss_and_accounts_impact(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = $this->createProduct(['stock_quantity' => 12, 'cost_price' => 1500]);

        $this->actingAs($admin)->post(route('admin.stock.adjustments.store'), [
            'product_id' => $product->id,
            'adjustment_type' => 'damaged',
            'quantity' => 2,
            'adjustment_date' => now()->toDateString(),
            'reason' => 'Water damage in storage',
        ])->assertRedirect();

        $this->assertSame(10, $product->fresh()->stock_quantity);

        $adj = StockAdjustment::latest('id')->firstOrFail();
        $this->assertSame(-2, $adj->quantity_changed);
        $this->assertSame(3000.0, (float) $adj->financial_impact);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_adjustment_id' => $adj->id,
            'movement_type' => 'damaged',
            'quantity_changed' => -2,
        ]);

        $this->assertDatabaseHas('expenses', [
            'stock_adjustment_id' => $adj->id,
            'expense_type' => 'inventory_loss',
            'amount' => 3000.00,
        ]);

        $this->assertDatabaseHas('account_transactions', [
            'source_type' => 'stock_adjustment',
            'source_id' => $adj->id,
            'account_name' => 'Inventory Loss / Write-off',
            'debit_amount' => 3000.00,
        ]);
    }

    public function test_manual_expense_and_accounts_reports_pdf_and_xlsx_exports_work(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $product = $this->createProduct(['stock_quantity' => 4, 'cost_price' => 2500]);

        // Record a manual operating expense
        $this->actingAs($admin)->post(route('admin.accounts.expenses.store'), [
            'category' => 'Rent',
            'description' => 'Showroom monthly rent',
            'amount' => 12000,
            'expense_date' => now()->toDateString(),
            'payment_method' => 'Bank Transfer',
        ])->assertRedirect(route('admin.accounts.index', ['tab' => 'expenses']));

        $expense = Expense::where('category', 'Rent')->firstOrFail();
        $this->assertSame(12000.0, (float) $expense->amount);

        // Accounts dashboard loads and shows financial summary + stock value (4 * 2500 = 10,000)
        $index = $this->actingAs($admin)->get(route('admin.accounts.index'))->assertOk();
        $index->assertSee('Total Income');
        $index->assertSee('Total Expenses');
        $index->assertSee('Stock Value');
        $index->assertSee('10,000.00');
        $index->assertSee('12,000.00');

        // Export all report types in both PDF and XLSX
        foreach (['income', 'expenses', 'purchases', 'debit_credit', 'complete', 'stock_valuation'] as $reportType) {
            $pdf = $this->actingAs($admin)->get(route('admin.accounts.reports.export', [
                'report_type' => $reportType,
                'format' => 'pdf',
            ]));
            $pdf->assertOk();
            $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

            $xlsx = $this->actingAs($admin)->get(route('admin.accounts.reports.export', [
                'report_type' => $reportType,
                'format' => 'xlsx',
            ]));
            $xlsx->assertOk();
            $this->assertStringContainsString(
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                (string) $xlsx->headers->get('content-type')
            );
        }
    }

    public function test_admin_sidebar_navigation_order_and_viewer_restrictions(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $viewer = User::factory()->create(['role' => UserRole::Viewer]);

        $html = $this->actingAs($admin)->get(route('admin.accounts.index'))->assertOk()->getContent();

        $posOverview = strpos($html, '<span>Overview</span>');
        $posOrders = strpos($html, '<span>Order Management</span>');
        $posBilling = strpos($html, '<span>Manual Billing</span>');
        $posStock = strpos($html, '<span>Stock Management</span>');
        $posAccounts = strpos($html, '<span>Accounts</span>');
        $posAnalytics = strpos($html, '<span>Visitor Analytics</span>');

        $this->assertNotFalse($posOverview);
        $this->assertTrue($posOverview < $posOrders);
        $this->assertTrue($posOrders < $posBilling);
        $this->assertTrue($posBilling < $posStock);
        $this->assertTrue($posStock < $posAccounts);
        $this->assertTrue($posAccounts < $posAnalytics);

        // Viewer cannot create purchases or expenses
        $this->actingAs($viewer)->post(route('admin.purchases.store'), [])->assertForbidden();
        $this->actingAs($viewer)->post(route('admin.accounts.expenses.store'), [])->assertForbidden();
    }
}
