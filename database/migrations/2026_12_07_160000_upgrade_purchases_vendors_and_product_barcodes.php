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
            Schema::create('vendors', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('phone', 30)->nullable();
                $table->string('email')->nullable();
                $table->string('gstin', 30)->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (! Schema::hasColumn('products', 'cost_price')) {
                    $table->decimal('cost_price', 12, 2)->nullable()->after('numeric_price');
                }
                if (! Schema::hasColumn('products', 'barcode')) {
                    $table->string('barcode', 64)->nullable()->unique()->after('sku');
                }
            });
        }

        if (Schema::hasTable('purchases')) {
            Schema::table('purchases', function (Blueprint $table) {
                if (! Schema::hasColumn('purchases', 'vendor_id')) {
                    $table->foreignId('vendor_id')->nullable()->after('purchase_number')->constrained('vendors')->nullOnDelete();
                }
                if (! Schema::hasColumn('purchases', 'vendor_gstin')) {
                    $table->string('vendor_gstin', 30)->nullable()->after('supplier_email');
                }
                if (! Schema::hasColumn('purchases', 'taxable_amount')) {
                    $table->decimal('taxable_amount', 12, 2)->default(0)->after('discount_amount');
                }
                if (! Schema::hasColumn('purchases', 'total_paid')) {
                    $table->decimal('total_paid', 12, 2)->default(0)->after('total_amount');
                }
                if (! Schema::hasColumn('purchases', 'balance_due')) {
                    $table->decimal('balance_due', 12, 2)->default(0)->after('total_paid');
                }
                if (! Schema::hasColumn('purchases', 'is_split_payment')) {
                    $table->boolean('is_split_payment')->default(false)->after('payment_status');
                }
                if (! Schema::hasColumn('purchases', 'payment_reference')) {
                    $table->string('payment_reference', 120)->nullable()->after('is_split_payment');
                }
            });
        }

        if (! Schema::hasTable('purchase_payments')) {
            Schema::create('purchase_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
                $table->string('payment_method', 50);
                $table->decimal('amount', 12, 2);
                $table->string('payment_reference', 120)->nullable();
                $table->date('paid_at');
                $table->string('notes', 255)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_payments');

        if (Schema::hasTable('purchases')) {
            Schema::table('purchases', function (Blueprint $table) {
                if (Schema::hasColumn('purchases', 'vendor_id')) {
                    $table->dropConstrainedForeignId('vendor_id');
                }
                foreach (['vendor_gstin', 'taxable_amount', 'total_paid', 'balance_due', 'is_split_payment', 'payment_reference'] as $col) {
                    if (Schema::hasColumn('purchases', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table) {
                if (Schema::hasColumn('products', 'barcode')) {
                    $table->dropUnique(['barcode']);
                    $table->dropColumn('barcode');
                }
                if (Schema::hasColumn('products', 'cost_price')) {
                    $table->dropColumn('cost_price');
                }
            });
        }

        Schema::dropIfExists('vendors');
    }
};
