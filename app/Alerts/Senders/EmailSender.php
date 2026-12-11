<?php

namespace App\Alerts\Senders;

use App\Alerts\AlertMessage;
use App\Mail\AlertMail;
use App\Models\NotificationChannel;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the alert to the address in the channel config with the mailer of
 * the instance (MAIL_MAILER).
 */
class EmailSender implements ChannelSender
{
    public function send(NotificationChannel $channel, AlertMessage $message): void
    {
        Mail::to((string) ($channel->config['address'] ?? ''))->send(new AlertMail($message));
    }
}
