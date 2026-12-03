<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $targetExists = DB::table('users')
            ->where('email', 'info@menahem.co.in')
            ->exists();

        if (! $targetExists) {
            DB::table('users')
                ->where('email', 'admin@menahem.com')
                ->where('role', 'admin')
                ->update([
                    'email' => 'info@menahem.co.in',
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $legacyExists = DB::table('users')
            ->where('email', 'admin@menahem.com')
            ->exists();

        if (! $legacyExists) {
            DB::table('users')
                ->where('email', 'info@menahem.co.in')
                ->where('role', 'admin')
                ->update([
                    'email' => 'admin@menahem.com',
                    'updated_at' => now(),
                ]);
        }
    }
};
