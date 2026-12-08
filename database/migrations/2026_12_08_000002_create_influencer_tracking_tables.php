<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('influencers')) {
            Schema::create('influencers', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('contact_info')->nullable();
                $table->foreignId('coupon_id')->nullable()->unique()->constrained('coupons')->nullOnDelete();
                $table->string('commission_type', 20)->default('percentage'); // percentage | fixed
                $table->decimal('commission_rate', 10, 2)->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('influencer_commissions')) {
            Schema::create('influencer_commissions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('influencer_id')->constrained('influencers')->cascadeOnDelete();
                $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
                $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
                $table->decimal('order_amount', 12, 2)->default(0);
                $table->decimal('discount_amount', 12, 2)->default(0);
                $table->decimal('commission_amount', 12, 2)->default(0);
                $table->string('status', 30)->default('eligible')->index(); // eligible | cancelled | refunded | ineligible
                $table->timestamp('adjusted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('influencer_payments')) {
            Schema::create('influencer_payments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('influencer_id')->constrained('influencers')->cascadeOnDelete();
                $table->decimal('amount', 12, 2);
                $table->date('payment_date');
                $table->string('payment_method', 50);
                $table->string('transaction_reference', 120)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('influencer_payments');
        Schema::dropIfExists('influencer_commissions');
        Schema::dropIfExists('influencers');
    }
};
