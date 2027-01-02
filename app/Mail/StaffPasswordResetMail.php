<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StaffPasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $resetUrl,
        public int $ttlMinutes,
        public string $localeCode = 'ar',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('staff_auth.mail.subject', [], $this->localeCode),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'staff.auth.mail-reset',
            with: [
                'resetUrl' => $this->resetUrl,
                'ttlMinutes' => $this->ttlMinutes,
                'localeCode' => $this->localeCode,
            ],
        );
    }
}
