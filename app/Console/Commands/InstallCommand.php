<?php

namespace App\Console\Commands;

use App\Actions\Instance\CreateInstanceOwner;
use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Models\User;
use App\Support\Instance\ApiTokens;
use App\Support\Instance\LoginLink;
use App\Support\Instance\McpConnect;
use App\Support\Instance\Projects;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\text;

/**
 * Prepares a new self-hosted instance and creates its owner, the first
 * organization and the first project.
 *
 * The command is safe to run again. It creates the storage link only when it
 * is missing, and it creates no second owner. A second run returns
 * `"status":"exists"` and exits 0.
 *
 * The owner gets a random password that nobody sees. The command returns a
 * one-time `login_url` instead, and the DSN and the Rollbar token of the
 * first project (`Projects::sdk()`).
 *
 * `--with-token=<name>` also creates a product API token for the owner and
 * returns the `connect` object: the `claude mcp add` and `codex mcp add`
 * lines for `/mcp`. Each run creates a new token.
 *
 * `--prepare` and its text output are part of the Docker entrypoint
 * (`deploy/docker/entrypoint.d/60-rustybar-setup.sh`). Keep them stable.
 */
class InstallCommand extends Command
{
    use WritesJsonOutput;

    protected $signature = 'rustybar:install
        {--name= : The name of the owner}
        {--email= : The email of the owner}
        {--organization= : The name of the first organization}
        {--project= : The name of the first project}
        {--prepare : Prepare the instance only, and create no account}
        {--with-token= : Also create an API token with this name for the owner, and return the MCP connect commands}
        {--json : Write one JSON object to stdout}';

    protected $description = 'Prepare this instance and create the owner, the organization and the first project';

    /** @var array<string, string> */
    private array $prepared = [];

    public function handle(CreateInstanceOwner $owners): int
    {
        $this->prepareStorageLink();

        if ($this->option('prepare')) {
            return $this->respond(self::EXIT_OK, ['status' => 'prepared', 'prepared' => $this->prepared]);
        }

        if ($this->option('with-token') !== null && trim((string) $this->option('with-token')) === '') {
            return $this->failWith(self::EXIT_BAD_INPUT, 'invalid_token_name', 'The --with-token option needs a name.', 'Run the command again with --with-token=agent.');
        }

        if ($owner = User::query()->where('is_owner', true)->orderBy('id')->first()) {
            $this->note("An owner already exists ({$owner->email}). No account was created.");

            return $this->finish($owner, 'exists');
        }

        if (User::query()->exists()) {
            return $this->failWith(
                self::EXIT_CONFLICT,
                'users_without_owner',
                'This instance has users, but no owner. The install command creates only the first user.',
                'Make an existing user the owner in the database: set users.is_owner to true.',
            );
        }

        return $this->createOwner($owners);
    }

    private function createOwner(CreateInstanceOwner $owners): int
    {
        $input = $this->ownerInput();

        if (is_int($input)) {
            return $input;
        }

        try {
            $owner = $owners->create($input);
        } catch (ValidationException $exception) {
            $messages = collect($exception->errors())->flatten()->all();

            if (! $this->wantsJson()) {
                foreach ($messages as $message) {
                    $this->components->error($message);
                }
            }

            return $this->respond(self::EXIT_BAD_INPUT, ['status' => 'invalid'], array_map(
                fn (string $message): array => self::errorItem('invalid_input', $message, 'Correct the option and run the command again.'),
                $messages,
            ));
        }

        $this->note("Created the owner {$owner->email}.");
        $this->warnUser('Back up the app key now (/data/.secrets/app_key in the Docker image). The key encrypts the notification settings.');

        return $this->finish($owner, 'created');
    }

    /**
     * @return array{name: string, email: string, password: string, organization: string|null, project: string|null}|int
     */
    private function ownerInput(): array|int
    {
        $interactive = $this->input->isInteractive() && ! $this->wantsJson();
        $name = $this->option('name') ?: ($interactive ? text('Name', required: true) : null);
        $email = $this->option('email') ?: ($interactive ? text('Email', required: true) : null);

        if (! $name || ! $email) {
            return $this->failWith(
                self::EXIT_BAD_INPUT,
                'missing_option',
                'Give --name and --email to create the owner.',
                'Run php artisan rustybar:install --name="Your Name" --email=you@example.com --json.',
            );
        }

        return [
            'name' => (string) $name,
            'email' => (string) $email,
            // Nobody sees the random password. The owner logs in with the
            // one-time login URL, and can set a password in the settings.
            'password' => Str::password(40),
            'organization' => $this->option('organization'),
            'project' => $this->option('project'),
        ];
    }

    /**
     * Writes the result of a run that has an owner.
     */
    private function finish(User $owner, string $status): int
    {
        $organization = $owner->organizations()->orderBy('organizations.id')->first();
        $project = $organization?->projects()->orderBy('id')->first();

        $data = [
            'status' => $status,
            'owner' => ['id' => $owner->id, 'name' => $owner->name, 'email' => $owner->email],
            'organization' => $organization
                ? ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug]
                : null,
            'project' => $project ? Projects::sdk($project) : null,
            'app_url' => (string) config('app.url'),
            'login_url' => LoginLink::create($owner),
            'login_url_expires_in_minutes' => LoginLink::MINUTES,
            'next_steps' => [
                'sentry' => 'Set the DSN of the Sentry SDK to project.dsn.',
                'rollbar' => 'Set the access token of the Rollbar SDK to project.rollbar.access_token. For rollbar-php, rollbar-laravel and pyrollbar, set the endpoint to project.rollbar.endpoint. For rollbar.js, set the endpoint to project.rollbar.item_url.',
            ],
            'prepared' => $this->prepared,
        ];

        // Each run with --with-token creates a new token. A token value is
        // shown one time, so a second run cannot return the first token.
        if (($tokenName = $this->option('with-token')) !== null) {
            $token = ApiTokens::create($owner, (string) $tokenName);
            $data['token'] = ApiTokens::describe($token->accessToken) + ['value' => $token->plainTextToken];
            $data['connect'] = McpConnect::summary($token->plainTextToken);
        }

        if (! $this->wantsJson()) {
            $this->printResult($data);
        }

        return $this->respond(self::EXIT_OK, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function printResult(array $data): void
    {
        $this->newLine();
        $this->line('  Log in one time with this link. It expires in '.LoginLink::MINUTES.' minutes:');
        $this->line("  {$data['login_url']}");

        if (is_array($data['project'])) {
            $this->newLine();
            $this->line("  Send the errors of \"{$data['project']['name']}\" with a Sentry SDK. Use this DSN:");
            $this->line("  {$data['project']['dsn']}");
            $this->newLine();
            $this->line('  Or use a Rollbar SDK with this access token:');
            $this->line("  {$data['project']['rollbar']['access_token']}");
            $this->line('  The endpoint for rollbar-php, rollbar-laravel and pyrollbar:');
            $this->line("  {$data['project']['rollbar']['endpoint']}");
            $this->line('  The endpoint for rollbar.js:');
            $this->line("  {$data['project']['rollbar']['item_url']}");
        }

        if (isset($data['token'], $data['connect'])) {
            $this->newLine();
            $this->line("  API token \"{$data['token']['name']}\": {$data['token']['value']}");
            $this->line('  Keep this token now. The command does not show it again.');
            $this->newLine();
            $this->line('  Connect Claude Code. Export the token, then add the server:');
            $this->line('  '.$data['connect']['env']);
            $this->line('  '.$data['connect']['claude']);
        }

        $this->newLine();
    }

    /**
     * The public disk serves the uploaded files through public/storage.
     */
    private function prepareStorageLink(): void
    {
        if (file_exists(public_path('storage'))) {
            $this->prepared['storage_link'] = 'exists';

            return;
        }

        $this->callSilently('storage:link');
        $this->prepared['storage_link'] = 'created';
    }
}
