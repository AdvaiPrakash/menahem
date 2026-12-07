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
        if (! Schema::hasTable('vendors')) {
            Schema::create('vendors', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('gst_number', 50)->nullable();
                $table->text('address')->nullable();
                $table->string('phone', 30)->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('purchases')) {
            Schema::create('purchases', function (Blueprint $table): void {
                $table->id();
                $table->string('purchase_number', 50)->unique();
                $table->string('submission_token', 100)->nullable()->unique();
                $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
                $table->string('vendor_name');
                $table->string('vendor_gst', 50)->nullable();
                $table->text('vendor_address')->nullable();
                $table->string('vendor_phone', 30)->nullable();
                $table->date('purchase_date')->index();
                $table->string('payment_method', 50)->default('Cash');
                $table->decimal('total_amount', 12, 2)->default(0);
                $table->decimal('amount_paid', 12, 2)->default(0);
                $table->decimal('balance_amount', 12, 2)->default(0);
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('purchase_items')) {
            Schema::create('purchase_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('product_name');
                $table->text('product_details')->nullable();
                $table->decimal('cost_price', 12, 2);
                $table->integer('quantity');
                $table->decimal('total_cost', 12, 2);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('product_units')) {
            Schema::create('product_units', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
                $table->foreignId('purchase_item_id')->nullable()->constrained('purchase_items')->nullOnDelete();
                $table->string('unit_code', 80)->unique();
                $table->string('status', 30)->default('in_stock')->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'unique_code')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->string('unique_code', 60)->nullable()->unique()->after('sku');
            });
        }

        if (Schema::hasTable('stock_movements') && ! Schema::hasColumn('stock_movements', 'purchase_id')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                $table->unsignedBigInteger('purchase_id')->nullable()->index()->after('order_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('stock_movements') && Schema::hasColumn('stock_movements', 'purchase_id')) {
            Schema::table('stock_movements', function (Blueprint $table): void {
                $table->dropColumn('purchase_id');
            });
        }

        if (Schema::hasTable('products') && Schema::hasColumn('products', 'unique_code')) {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropUnique(['unique_code']);
                $table->dropColumn('unique_code');
            });
        }

        Schema::dropIfExists('product_units');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('vendors');
    }
};
