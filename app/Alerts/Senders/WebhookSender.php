<?php

namespace App\Alerts\Senders;

use App\Alerts\AlertMessage;
use App\Alerts\WebhookSignature;
use App\Alerts\WebhookUrl;
use App\Models\NotificationChannel;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Posts the alert as JSON to any URL, with an HMAC-SHA256 signature. The
 * headers are X-Rustybar-Event, X-Rustybar-Delivery, X-Rustybar-Timestamp
 * and X-Rustybar-Signature (see WebhookSignature).
 */
class WebhookSender implements ChannelSender
{
    public const USER_AGENT = 'rustybar-webhook/1.0';

    public function send(NotificationChannel $channel, AlertMessage $message): void
    {
        $url = (string) ($channel->config['url'] ?? '');

        // The DNS answer can change after the channel was saved.
        if (($error = WebhookUrl::error(NotificationChannel::TYPE_WEBHOOK, $url)) !== null) {
            throw new RuntimeException($error);
        }

        $body = (string) json_encode($message->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;

        Http::timeout(10)
            ->withoutRedirecting()
            ->withHeaders([
                'User-Agent' => self::USER_AGENT,
                'X-Rustybar-Event' => (string) $message->data['type'],
                'X-Rustybar-Delivery' => (string) $message->data['delivery_id'],
                'X-Rustybar-Timestamp' => $timestamp,
                WebhookSignature::HEADER => WebhookSignature::sign($timestamp, $body, (string) ($channel->config['secret'] ?? '')),
            ])
            ->withBody($body, 'application/json')
            ->post($url)
            ->throw();
    }
}
