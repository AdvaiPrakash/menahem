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
        Schema::create('email_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('idempotency_key', 191)->nullable()->unique();
            $table->string('email_type', 64)->index();
            $table->nullableMorphs('emailable');
            $table->string('mailable_class', 191)->nullable();
            $table->json('payload')->nullable();
            $table->string('recipient_email', 255)->index();
            $table->string('recipient_name', 255)->nullable();
            $table->string('subject', 255);
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('smtp_message_id', 255)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('scheduled_for')->nullable()->index();
            $table->timestamp('last_attempted_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamps();

            $table->index(['status', 'sent_at'], 'email_logs_status_sent_at_idx');
            $table->index(['status', 'last_attempted_at'], 'email_logs_status_last_attempt_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_logs');
    }
};
