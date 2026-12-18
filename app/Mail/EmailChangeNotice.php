<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class EmailChangeNotice extends Mailable
{
    public function __construct(public readonly ?string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Solicitação de troca de e-mail do Cine');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.email-change-notice');
    }
}
