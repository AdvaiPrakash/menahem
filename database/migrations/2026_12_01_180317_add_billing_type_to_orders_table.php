<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'billing_type')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->string('billing_type', 20)->default('website')->index()->after('order_status');
            });

            DB::table('orders')->select(['id', 'customer_email', 'shipping_address'])->orderBy('id')->chunk(100, function ($orders): void {
                foreach ($orders as $row) {
                    $shipping = is_string($row->shipping_address)
                        ? json_decode($row->shipping_address, true)
                        : (is_array($row->shipping_address) ? $row->shipping_address : []);
                    $mode = (string) ($shipping['billing_mode'] ?? '');
                    $email = strtolower((string) ($row->customer_email ?? ''));

                    $billingType = 'website';
                    if ($mode === 'walk_in' || str_starts_with($email, 'walkin+')) {
                        $billingType = 'walk_in';
                    } elseif ($mode === 'manual_order') {
                        $billingType = 'manual_order';
                    }

                    DB::table('orders')->where('id', $row->id)->update(['billing_type' => $billingType]);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'billing_type')) {
            Schema::table('orders', function (Blueprint $table): void {
                $table->dropIndex(['billing_type']);
                $table->dropColumn('billing_type');
            });
        }
    }
};
