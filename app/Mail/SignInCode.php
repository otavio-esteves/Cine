<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class SignInCode extends Mailable
{
    public function __construct(public readonly string $code, public readonly bool $emailChange = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->emailChange ? 'Confirme seu novo e-mail do Cine' : 'Seu código de verificação do Cine');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.sign-in-code');
    }
}
