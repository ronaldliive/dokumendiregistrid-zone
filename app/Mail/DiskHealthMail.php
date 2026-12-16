<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Content;

class DiskHealthMail extends RecheckHealthMail
{
    public function content(): Content
    {
        return new Content(markdown: 'emails.disk-health', with: [
            'url' => route('recheck.index'),
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->recovered
            ? 'Dokumendiregistrid: kettaruumi seis normaliseerus'
            : 'Dokumendiregistrid: kettaruum või andmebaasi kasv vajab tähelepanu');
    }
}
