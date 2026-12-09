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
        if (! Schema::hasTable('products')) {
            return;
        }

        try {
            Schema::table('products', function (Blueprint $table): void {
                $table->index('name', 'products_name_idx');
                if (Schema::hasColumn('products', 'is_active')) {
                    $table->index(['is_active', 'in_stock', 'sort_order'], 'products_active_stock_sort_idx');
                }
            });
        } catch (Throwable $e) {
            // Index already exists on target connection
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        try {
            Schema::table('products', function (Blueprint $table): void {
                $table->dropIndex('products_name_idx');
                $table->dropIndex('products_active_stock_sort_idx');
            });
        } catch (Throwable $e) {
            // Ignore if already dropped
        }
    }
};
