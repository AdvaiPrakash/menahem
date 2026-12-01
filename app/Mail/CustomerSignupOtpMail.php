<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerSignupOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $customerName,
        public string $otp,
        public int $expiresInMinutes,
        public string $businessName,
        public string $fromAddress
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address($this->fromAddress, $this->businessName),
            subject: "{$this->otp} is your {$this->businessName} verification code",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.customer-signup-otp',
        );
    }
}
