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
            ->where('email', 'menahem2026@gmail.com')
            ->exists();

        if (! $targetExists) {
            DB::table('users')
                ->whereIn('email', ['admin@menahem.com', 'info@menahem.co.in'])
                ->where('role', 'admin')
                ->update([
                    'email' => 'menahem2026@gmail.com',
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

        $previousExists = DB::table('users')
            ->where('email', 'info@menahem.co.in')
            ->exists();

        if (! $previousExists) {
            DB::table('users')
                ->where('email', 'menahem2026@gmail.com')
                ->where('role', 'admin')
                ->update([
                    'email' => 'info@menahem.co.in',
                    'updated_at' => now(),
                ]);
        }
    }
};
