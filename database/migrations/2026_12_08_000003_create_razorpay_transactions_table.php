<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('razorpay_transactions')) {
            Schema::create('razorpay_transactions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('order_id')->nullable()->unique()->constrained('orders')->nullOnDelete();
                $table->string('razorpay_payment_id', 100)->nullable()->unique();
                $table->timestamp('payment_date')->nullable()->index();
                $table->string('expense_category', 100)->default('Razorpay Payment Gateway Charges');
                $table->decimal('order_amount', 12, 2)->default(0);
                $table->decimal('gateway_fee', 12, 2)->default(0);
                $table->decimal('gateway_tax', 12, 2)->default(0);
                $table->decimal('total_deduction', 12, 2)->default(0);
                $table->decimal('settlement_adjustment', 12, 2)->default(0);
                $table->decimal('net_settlement_amount', 12, 2)->default(0);
                $table->string('settlement_id', 100)->nullable();
                $table->string('reconciliation_status', 30)->default('pending')->index();
                $table->timestamp('reconciled_at')->nullable();
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('razorpay_transactions');
    }
};
