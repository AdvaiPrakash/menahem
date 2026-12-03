<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class EmailLog extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_SENDING = 'sending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_FAILED = 'failed';

    public const STATUS_UNCERTAIN = 'uncertain';

    protected $fillable = [
        'idempotency_key',
        'email_type',
        'emailable_type',
        'emailable_id',
        'mailable_class',
        'payload',
        'recipient_email',
        'recipient_name',
        'subject',
        'status',
        'attempts',
        'smtp_message_id',
        'error_message',
        'scheduled_for',
        'last_attempted_at',
        'sent_at',
    ];

    /**
     * Get the attribute casts for the model.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'scheduled_for' => 'datetime',
            'last_attempted_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /**
     * Get the parent model associated with this email log (Order, Invoice, Inquiry, User, etc.).
     */
    public function emailable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isSending(): bool
    {
        return $this->status === self::STATUS_SENDING;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isUncertain(): bool
    {
        return $this->status === self::STATUS_UNCERTAIN;
    }

    public function isRetryable(bool $allowUncertain = false): bool
    {
        if ($this->isFailed()) {
            return true;
        }

        if ($allowUncertain && $this->isUncertain()) {
            return true;
        }

        return false;
    }

    /**
     * Human-readable status label that distinguishes SMTP acceptance from inbox delivery.
     */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending',
            self::STATUS_SENDING => 'Sending',
            self::STATUS_ACCEPTED => 'SMTP Accepted',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_UNCERTAIN => 'Uncertain (Needs Review)',
            default => ucfirst((string) $this->status),
        };
    }
}
