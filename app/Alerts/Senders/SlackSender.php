<?php

namespace App\Alerts\Senders;

use App\Alerts\AlertMessage;
use App\Alerts\WebhookUrl;
use App\Models\NotificationChannel;

/**
 * Posts the alert to a Slack incoming webhook.
 *
 * The event text comes from the monitored app. The sender escapes &, < and >,
 * so the text cannot make a mention (<!channel>, <@U123>) or a link
 * (<https://x|y>). A fact in a code span has no backtick, so it cannot close
 * the span. `verbatim` stops the automatic links and mentions of Slack.
 */
class SlackSender implements ChannelSender
{
    public function send(NotificationChannel $channel, AlertMessage $message): void
    {
        $lines = ['*'.self::escape($message->headline()).'*', self::escape($message->summary())];

        foreach ($message->facts() as $label => $value) {
            $lines[] = $label.': `'.self::escape(str_replace('`', '', $value)).'`';
        }

        if ($message->url() !== null) {
            $lines[] = '<'.self::escape($message->url()).'|Open the issue>';
        }

        WebhookUrl::client(NotificationChannel::TYPE_SLACK, (string) ($channel->config['url'] ?? ''))
            ->asJson()
            ->post((string) ($channel->config['url'] ?? ''), [
                'text' => self::escape($message->headline().': '.$message->summary()),
                'unfurl_links' => false,
                'unfurl_media' => false,
                'blocks' => [
                    ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => implode("\n", $lines), 'verbatim' => true]],
                ],
            ])
            ->throw();
    }

    /**
     * The three characters that Slack reads as control characters.
     */
    public static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
