<?php

namespace App\Mcp\Admin\Tools;

use App\Mcp\Admin\AdminTool;
use App\Models\Project;
use App\Support\Instance\Projects;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('set-setting')]
#[Title('Set a project setting')]
#[Description('Changes one setting of a project from the allowlist that get-settings returns: event_retention_days (1 to 3650; a lower value lets the retention job delete older events), rate_limit_per_minute (a number, or none) and scrub_defaults (true or false; false sends personal data to the database). The Rust ingest reads the new value within 5 seconds. Without confirm: true, the tool returns a preview and changes nothing. Settings from the environment cannot change here.')]
#[IsReadOnly(false)]
#[IsDestructive]
#[IsIdempotent]
#[IsOpenWorld(false)]
class SetSettingTool extends AdminTool
{
    /**
     * The project columns that this tool can change, with a description of
     * the allowed values. Each other setting stays in the dashboard or in the
     * environment.
     */
    public const ALLOWED = [
        'event_retention_days' => 'An integer from 1 to 3650.',
        'rate_limit_per_minute' => 'An integer from 1 to 1000000, or none for no project limit.',
        'scrub_defaults' => 'true or false.',
    ];

    public function handle(Request $request): Response
    {
        return $this->audited($request, function () use ($request): Response {
            $input = $request->validate([
                'project' => ['required', 'string', 'max:255'],
                'key' => ['required', 'string'],
                'value' => ['required'],
                'confirm' => ['nullable', 'boolean'],
            ]);

            if (! array_key_exists($input['key'], self::ALLOWED)) {
                return self::error('setting_not_allowed', "The setting `{$input['key']}` cannot change through this tool.", 'Call `get-settings` to read the settings that can change.', ['allowed' => array_keys(self::ALLOWED)]);
            }

            $project = Projects::find((string) $input['project']);

            if (! $project) {
                return self::error('project_not_found', "No project has the id or slug `{$input['project']}`.", 'Call `list-projects` to read the projects.');
            }

            $value = self::parse($input['key'], $input['value']);

            if ($value === false && $input['key'] !== 'scrub_defaults') {
                return self::error('invalid_setting_value', "The value `{$input['value']}` is not allowed for `{$input['key']}`.", self::ALLOWED[$input['key']], ['allowed' => self::ALLOWED[$input['key']]]);
            }

            if ($input['key'] === 'scrub_defaults' && ! is_bool($value)) {
                return self::error('invalid_setting_value', "The value `{$input['value']}` is not allowed for `scrub_defaults`.", self::ALLOWED['scrub_defaults']);
            }

            $before = $project->getAttribute($input['key']);
            $change = ['project' => ['id' => $project->id, 'slug' => $project->slug], 'key' => $input['key'], 'previous' => $before, 'value' => $value];

            if ($preview = $this->preview($request, ['action' => 'set'] + $change)) {
                return $preview;
            }

            $project->forceFill([$input['key'] => $value])->save();

            return self::ok($change + ['status' => $before === $value ? 'unchanged' : 'changed']);
        });
    }

    /**
     * The typed value, or false when the value is not allowed.
     */
    private static function parse(string $key, mixed $raw): int|bool|null
    {
        $text = strtolower(trim(is_bool($raw) ? ($raw ? 'true' : 'false') : (string) $raw));

        return match ($key) {
            'event_retention_days' => ctype_digit($text) && (int) $text >= 1 && (int) $text <= 3650 ? (int) $text : false,
            'rate_limit_per_minute' => match (true) {
                in_array($text, ['none', 'null', ''], true) => null,
                ctype_digit($text) && (int) $text >= 1 && (int) $text <= 1_000_000 => (int) $text,
                default => false,
            },
            'scrub_defaults' => match ($text) {
                'true', '1' => true,
                'false', '0' => false,
                default => null,
            },
            default => false,
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'project' => $schema->string()->description('The project id or slug from list-projects.')->required(),
            'key' => $schema->string()->enum(array_keys(self::ALLOWED))->description('The setting to change.')->required(),
            'value' => $schema->string()->description('The new value. get-settings lists the allowed values.')->required(),
            'confirm' => $schema->boolean()->description('Set to true after the human approved the preview.'),
        ];
    }

    /**
     * The current values of the allowed settings of a project.
     *
     * @return array<string, mixed>
     */
    public static function valuesOf(Project $project): array
    {
        return array_map(fn (string $key): mixed => $project->getAttribute($key), array_combine(array_keys(self::ALLOWED), array_keys(self::ALLOWED)));
    }
}
