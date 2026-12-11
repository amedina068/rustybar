<?php

namespace App\Alerts\Senders;

use App\Alerts\AlertMessage;
use App\Models\NotificationChannel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Posts the alert to a Discord webhook as one embed.
 */
class DiscordSender implements ChannelSender
{
    private const COLORS = [
        'fatal' => 0xB91C1C,
        'error' => 0xDC2626,
        'warning' => 0xD97706,
        'info' => 0x2563EB,
        'debug' => 0x737373,
    ];

    public function send(NotificationChannel $channel, AlertMessage $message): void
    {
        $level = $message->data['issue']['level'] ?? 'info';
        $fields = [];

        foreach ($message->facts() as $label => $value) {
            $fields[] = ['name' => $label, 'value' => Str::limit($value, 1000), 'inline' => true];
        }

        Http::timeout(10)
            ->withoutRedirecting()
            ->asJson()
            ->post((string) ($channel->config['url'] ?? ''), [
                'content' => $message->headline(),
                'allowed_mentions' => ['parse' => []],
                'embeds' => [array_filter([
                    'title' => Str::limit($message->summary(), 250),
                    'url' => $message->url(),
                    'color' => self::COLORS[$level] ?? self::COLORS['info'],
                    'fields' => $fields,
                ], fn (mixed $value): bool => $value !== null && $value !== [])],
            ])
            ->throw();
    }
}
