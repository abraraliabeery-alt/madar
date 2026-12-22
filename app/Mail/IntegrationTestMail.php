<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Short message used to check a company's SMTP settings. */
class IntegrationTestMail extends Mailable
{
    public function __construct(public string $fromAddress, public ?string $fromName = null)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address($this->fromAddress, $this->fromName), subject: 'Madar — SMTP connection test / اختبار ربط البريد');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p dir="rtl">تم ربط بريد شركتك بنجاح.</p><p>Your mail server is connected.</p>');
    }
}
