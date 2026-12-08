<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Обавештење из шаблона. Наслов и текст стижу већ попуњени. Уз радно место одговор иде
 * на адресу из шаблона (Reply-To); опште обавештење је аутоматска порука без одговора.
 */
class ObavestenjeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $naslov,
        public string $tekst,
        public ?string $odgovorNa = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: $this->odgovorNa ? [new Address($this->odgovorNa)] : [],
            subject: $this->naslov,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.obavestenje',
        );
    }
}
