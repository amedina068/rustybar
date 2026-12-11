<?php

namespace App\Alerts;

use App\Alerts\Senders\ChannelSender;
use App\Alerts\Senders\DiscordSender;
use App\Alerts\Senders\EmailSender;
use App\Alerts\Senders\SlackSender;
use App\Alerts\Senders\WebhookSender;
use App\Models\NotificationChannel;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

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
     *
     * A failure throws ChannelSendFailed with a safe message. The message
     * never holds the response body or the address of the destination.
     *
     * @throws ChannelSendFailed
     */
    public static function deliver(NotificationChannel $channel, AlertMessage $message): void
    {
        try {
            self::for($channel->type)->send($channel, $message);
        } catch (Throwable $exception) {
            $error = self::safeMessage($exception);

            $channel->forceFill([
                'last_error' => mb_substr($error, 0, 1000),
                'last_error_at' => now(),
            ])->save();

            throw new ChannelSendFailed($error, 0, $exception);
        }

        if ($channel->last_error !== null) {
            $channel->forceFill(['last_error' => null, 'last_error_at' => null])->save();
        }
    }

    /**
     * The text of a failure for the channel list and the toast. The body of
     * an HTTP answer can hold data of an internal service, so the text holds
     * only the status code.
     */
    public static function safeMessage(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof WebhookUrlRefused, $exception instanceof ChannelSendFailed => $exception->getMessage(),
            $exception instanceof RequestException => "The destination answered with HTTP {$exception->response->status()}.",
            $exception instanceof ConnectionException => 'rustybar could not connect to the destination, or the destination did not answer in 10 seconds.',
            $exception instanceof TransportExceptionInterface => 'The mail server refused the email: '.Str::limit($exception->getMessage(), 300),
            default => 'The send failed ('.class_basename($exception).').',
        };
    }
}
