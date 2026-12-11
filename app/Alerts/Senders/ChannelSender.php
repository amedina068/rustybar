<?php

namespace App\Alerts\Senders;

use App\Alerts\AlertMessage;
use App\Models\NotificationChannel;

interface ChannelSender
{
    /**
     * Sends the message. Throws an exception when the destination refuses
     * it, so the queue tries again.
     */
    public function send(NotificationChannel $channel, AlertMessage $message): void;
}
