<?php

namespace App\Http\Controllers\Organization;

use App\Alerts\AlertMessage;
use App\Alerts\ChannelSenders;
use App\Alerts\WebhookUrl;
use App\Http\Controllers\Controller;
use App\Models\NotificationChannel;
use App\Models\Organization;
use App\Support\CurrentOrganization;
use App\Support\IssueDetail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The notification channels of the organization: email, Slack, Discord and
 * generic webhooks. The alert rules of each project send to them.
 */
class NotificationChannelController extends Controller
{
    public function index(Request $request): Response
    {
        $organization = CurrentOrganization::orFail($request->user());
        $canManage = Gate::allows('manageChannels', $organization);

        return Inertia::render('channels/Index', [
            'channels' => $organization->notificationChannels()->withCount('alertRules')->orderBy('name')->get()
                ->map(fn (NotificationChannel $channel): array => [
                    'id' => $channel->id,
                    'type' => $channel->type,
                    'name' => $channel->name,
                    'is_active' => $channel->is_active,
                    'target' => self::target($channel),
                    'secret' => $canManage && $channel->type === NotificationChannel::TYPE_WEBHOOK ? ($channel->config['secret'] ?? null) : null,
                    'config' => $canManage ? self::editableConfig($channel) : null,
                    'last_error' => $channel->last_error,
                    'last_error_at' => IssueDetail::time($channel->last_error_at),
                    'rules_count' => $channel->alert_rules_count,
                ])->all(),
            'types' => array_keys(ChannelSenders::TYPES),
            'can' => ['manage' => $canManage],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->authorizeManage($request);
        $input = $this->validated($request, null);

        $config = $this->config($input['type'], $input);

        if ($input['type'] === NotificationChannel::TYPE_WEBHOOK) {
            $config['secret'] = 'whsec_'.Str::random(40);
        }

        $organization->notificationChannels()->create([
            'type' => $input['type'],
            'name' => trim($input['name']),
            'config' => $config,
            'is_active' => true,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Channel created. Send a test notification to check it.']);

        return back();
    }

    public function update(Request $request, NotificationChannel $channel): RedirectResponse
    {
        $organization = $this->authorizeManage($request);
        abort_unless($channel->organization_id === $organization->id, 404);

        $input = $this->validated($request, $channel);
        $config = $this->config($channel->type, $input);

        if ($channel->type === NotificationChannel::TYPE_WEBHOOK) {
            $config['secret'] = $request->boolean('rotate_secret') || ! isset($channel->config['secret'])
                ? 'whsec_'.Str::random(40)
                : $channel->config['secret'];
        }

        $channel->forceFill([
            'name' => trim($input['name']),
            'config' => $config,
            'is_active' => $request->boolean('is_active', $channel->is_active),
        ])->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Channel saved.']);

        return back();
    }

    public function destroy(Request $request, NotificationChannel $channel): RedirectResponse
    {
        $organization = $this->authorizeManage($request);
        abort_unless($channel->organization_id === $organization->id, 404);

        $channel->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Channel deleted.']);

        return back();
    }

    /**
     * Sends a test notification now, with no queue, and shows the result.
     */
    public function test(Request $request, NotificationChannel $channel): RedirectResponse
    {
        $organization = $this->authorizeManage($request);
        abort_unless($channel->organization_id === $organization->id, 404);

        try {
            ChannelSenders::deliver($channel, AlertMessage::test($channel));
        } catch (Throwable $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'The test failed: '.Str::limit(ChannelSenders::safeMessage($exception), 300)]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Test notification sent to {$channel->name}."]);

        return back();
    }

    private function authorizeManage(Request $request): Organization
    {
        $organization = CurrentOrganization::orFail($request->user());
        Gate::authorize('manageChannels', $organization);

        return $organization;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?NotificationChannel $channel): array
    {
        $type = $channel?->type ?? $request->input('type');

        $input = $request->validate([
            'type' => $channel === null ? ['required', Rule::in(array_keys(ChannelSenders::TYPES))] : ['prohibited'],
            'name' => ['required', 'string', 'max:255'],
            'address' => [Rule::requiredIf($type === NotificationChannel::TYPE_EMAIL), 'nullable', 'email', 'max:255'],
            'url' => [Rule::requiredIf($type !== NotificationChannel::TYPE_EMAIL), 'nullable', 'url', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'rotate_secret' => ['sometimes', 'boolean'],
        ]);

        if ($type !== NotificationChannel::TYPE_EMAIL) {
            WebhookUrl::check((string) $type, (string) $input['url']);
        }

        return $input + ['type' => $type];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function config(string $type, array $input): array
    {
        return $type === NotificationChannel::TYPE_EMAIL
            ? ['address' => Str::lower(trim((string) $input['address']))]
            : ['url' => trim((string) $input['url'])];
    }

    /**
     * The destination without the secret part of a webhook URL.
     */
    public static function target(NotificationChannel $channel): string
    {
        if ($channel->type === NotificationChannel::TYPE_EMAIL) {
            return (string) ($channel->config['address'] ?? '');
        }

        $url = (string) ($channel->config['url'] ?? '');
        $parts = parse_url($url);
        $path = (string) ($parts['path'] ?? '');

        if (in_array($channel->type, [NotificationChannel::TYPE_SLACK, NotificationChannel::TYPE_DISCORD], true)) {
            $path = Str::limit($path, 24, '…');
        }

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '').$path;
    }

    /**
     * The values of the edit form.
     *
     * @return array<string, string>
     */
    private static function editableConfig(NotificationChannel $channel): array
    {
        return $channel->type === NotificationChannel::TYPE_EMAIL
            ? ['address' => (string) ($channel->config['address'] ?? '')]
            : ['url' => (string) ($channel->config['url'] ?? '')];
    }
}
