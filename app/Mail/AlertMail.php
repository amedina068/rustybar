<?php

namespace App\Mail;

use App\Alerts\AlertMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class AlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public AlertMessage $alert) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: Str::limit($this->alert->headline().': '.$this->alert->summary(), 180),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.alert',
            with: [
                'headline' => $this->alert->headline(),
                'summary' => $this->alert->summary(),
                'facts' => $this->alert->facts(),
                'url' => $this->alert->url(),
            ],
        );
    }
}
