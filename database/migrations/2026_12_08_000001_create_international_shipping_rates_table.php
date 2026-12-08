<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('international_shipping_rates')) {
            Schema::create('international_shipping_rates', function (Blueprint $table): void {
                $table->id();
                $table->string('country_code', 2)->unique();
                $table->string('country_name', 120)->unique();
                $table->decimal('shipping_rate', 10, 2);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('international_shipping_rates');
    }
};
