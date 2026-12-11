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
                'headline' => self::markdownText($this->alert->headline()),
                'summary' => self::markdownText($this->alert->summary()),
                'facts' => array_map(self::markdownText(...), $this->alert->facts()),
                'url' => $this->alert->url(),
            ],
        );
    }

    /**
     * Makes event text safe for the markdown template. The text comes from
     * the monitored app. Blade escapes the HTML characters. This method puts
     * a backslash before each markdown character, and makes each line break
     * a space, so the text cannot make a link, a heading or a table cell.
     */
    public static function markdownText(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~:])/', '\\\\$1', $text);
    }
}
