<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('visitor_sessions')) {
            Schema::create('visitor_sessions', function (Blueprint $table): void {
                $table->id();
                $table->string('visitor_token', 64)->index();
                $table->string('session_id', 100)->index();
                $table->string('ip_hash', 64)->index();
                $table->string('country', 100)->default('Unknown')->index();
                $table->string('device_type', 20)->default('Desktop')->index();
                $table->string('browser', 40)->default('Other');
                $table->string('platform', 40)->default('Other');
                $table->string('landing_path', 255)->nullable();
                $table->unsignedInteger('visits_count')->default(1);
                $table->timestamp('first_seen_at')->nullable()->index();
                $table->timestamp('last_seen_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_sessions');
    }
};
