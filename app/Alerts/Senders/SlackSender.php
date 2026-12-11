<?php

namespace App\Alerts\Senders;

use App\Alerts\AlertMessage;
use App\Models\NotificationChannel;
use Illuminate\Support\Facades\Http;

/**
 * Posts the alert to a Slack incoming webhook.
 */
class SlackSender implements ChannelSender
{
    public function send(NotificationChannel $channel, AlertMessage $message): void
    {
        $lines = ["*{$message->headline()}*", $message->summary()];

        foreach ($message->facts() as $label => $value) {
            $lines[] = "{$label}: `{$value}`";
        }

        if ($message->url() !== null) {
            $lines[] = "<{$message->url()}|Open the issue>";
        }

        Http::timeout(10)
            ->withoutRedirecting()
            ->asJson()
            ->post((string) ($channel->config['url'] ?? ''), [
                'text' => $message->headline().': '.$message->summary(),
                'blocks' => [
                    ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => implode("\n", $lines)]],
                ],
            ])
            ->throw();
    }
}
