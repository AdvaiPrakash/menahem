<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'cost_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('cost_price', 12, 2)->default(0)->after('numeric_price');
            });
        }

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number')->unique();
            $table->date('purchase_date')->index();
            $table->string('supplier_name')->nullable();
            $table->string('supplier_contact')->nullable();
            $table->string('payment_method')->default('Cash');
            $table->string('payment_status')->default('paid');
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('additional_expenses', 12, 2)->default(0);
            $table->string('additional_expense_notes')->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->string('status')->default('completed')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_name');
            $table->string('product_sku')->nullable();
            $table->integer('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number')->unique();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('adjustment_type')->index();
            $table->integer('quantity_changed');
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->decimal('financial_impact', 12, 2)->default(0);
            $table->date('adjustment_date')->index();
            $table->string('reason');
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            if (! Schema::hasColumn('stock_movements', 'purchase_id')) {
                $table->unsignedBigInteger('purchase_id')->nullable()->index()->after('order_id');
            }
            if (! Schema::hasColumn('stock_movements', 'stock_adjustment_id')) {
                $table->unsignedBigInteger('stock_adjustment_id')->nullable()->index()->after('purchase_id');
            }
            if (! Schema::hasColumn('stock_movements', 'unit_cost')) {
                $table->decimal('unit_cost', 12, 2)->nullable()->after('updated_quantity');
            }
            if (! Schema::hasColumn('stock_movements', 'total_cost')) {
                $table->decimal('total_cost', 12, 2)->nullable()->after('unit_cost');
            }
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number')->unique();
            $table->foreignId('purchase_id')->nullable()->unique()->constrained('purchases')->nullOnDelete();
            $table->foreignId('stock_adjustment_id')->nullable()->unique()->constrained('stock_adjustments')->nullOnDelete();
            $table->string('expense_type')->default('operating')->index();
            $table->string('category')->index();
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->date('expense_date')->index();
            $table->string('payment_method')->default('Cash');
            $table->string('status')->default('active')->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('account_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('entry_group_id')->index();
            $table->date('transaction_date')->index();
            $table->string('reference_number')->index();
            $table->string('source_type')->index();
            $table->unsignedBigInteger('source_id')->nullable()->index();
            $table->string('account_name')->index();
            $table->string('account_type')->index();
            $table->string('entry_type')->index();
            $table->decimal('debit_amount', 12, 2)->default(0);
            $table->decimal('credit_amount', 12, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->string('description');
            $table->text('notes')->nullable();
            $table->boolean('is_reversal')->default(false);
            $table->unsignedBigInteger('reversed_entry_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_transactions');
        Schema::dropIfExists('expenses');

        Schema::table('stock_movements', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('stock_movements', 'purchase_id') ? 'purchase_id' : null,
                Schema::hasColumn('stock_movements', 'stock_adjustment_id') ? 'stock_adjustment_id' : null,
                Schema::hasColumn('stock_movements', 'unit_cost') ? 'unit_cost' : null,
                Schema::hasColumn('stock_movements', 'total_cost') ? 'total_cost' : null,
            ]);
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');

        if (Schema::hasColumn('products', 'cost_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('cost_price');
            });
        }
    }
};
