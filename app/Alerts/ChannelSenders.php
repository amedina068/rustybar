<?php

namespace App\Alerts;

use App\Alerts\Senders\ChannelSender;
use App\Alerts\Senders\DiscordSender;
use App\Alerts\Senders\EmailSender;
use App\Alerts\Senders\SlackSender;
use App\Alerts\Senders\WebhookSender;
use App\Models\NotificationChannel;
use InvalidArgumentException;

final class ChannelSenders
{
    public const TYPES = [
        NotificationChannel::TYPE_EMAIL => EmailSender::class,
        NotificationChannel::TYPE_SLACK => SlackSender::class,
        NotificationChannel::TYPE_DISCORD => DiscordSender::class,
        NotificationChannel::TYPE_WEBHOOK => WebhookSender::class,
    ];

    public static function for(string $type): ChannelSender
    {
        $class = self::TYPES[$type] ?? throw new InvalidArgumentException("The channel type {$type} does not exist.");

        return app($class);
    }

    /**
     * Sends the message and keeps the result on the channel: a failure
     * writes last_error, and a success clears it.
     */
    public static function deliver(NotificationChannel $channel, AlertMessage $message): void
    {
        try {
            self::for($channel->type)->send($channel, $message);
        } catch (\Throwable $exception) {
            $channel->forceFill([
                'last_error' => mb_substr($exception->getMessage(), 0, 1000),
                'last_error_at' => now(),
            ])->save();

            throw $exception;
        }

        if ($channel->last_error !== null) {
            $channel->forceFill(['last_error' => null, 'last_error_at' => null])->save();
        }
    }
}
