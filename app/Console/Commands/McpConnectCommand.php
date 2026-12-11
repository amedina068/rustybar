<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Models\User;
use App\Support\Instance\ApiTokens;
use App\Support\Instance\McpConnect;
use Illuminate\Console\Command;

/**
 * Prints the command or the config that connects an MCP client to `/mcp`.
 *
 * The command lines read the token from RUSTYBAR_TOKEN. With `--token=new`,
 * the command creates a product token for the user and gives it only in the
 * `env` export line, in the `json` config and in the `token` object.
 */
class McpConnectCommand extends Command
{
    use WritesJsonOutput;

    protected $signature = 'rustybar:mcp:connect
        {--client=claude : claude, codex, cursor or json}
        {--token= : Give "new" to create a token and put it in the output}
        {--user= : The email of the user for --token=new. The default is the first owner}
        {--json : Write one JSON object to stdout}';

    protected $description = 'Print the command or config that connects an MCP client to this instance';

    public function handle(): int
    {
        $client = strtolower((string) $this->option('client'));

        if (! in_array($client, McpConnect::CLIENTS, true)) {
            return $this->failWith(self::EXIT_BAD_INPUT, 'invalid_client', "The client \"{$client}\" is not known.", 'Use --client=claude, codex, cursor or json.');
        }

        $tokenOption = $this->option('token');
        $plainText = null;
        $token = null;

        if ($tokenOption !== null) {
            if ($tokenOption !== 'new') {
                return $this->failWith(self::EXIT_BAD_INPUT, 'invalid_token_option', 'The --token option takes only the value "new".', 'Run the command again with --token=new, or without --token.');
            }

            $user = $this->option('user')
                ? User::query()->where('email', $this->option('user'))->first()
                : User::query()->where('is_owner', true)->orderBy('id')->first();

            if (! $user) {
                return $this->failWith(self::EXIT_BAD_INPUT, 'user_not_found', 'No user matches for the new token.', 'Run php artisan rustybar:install first, or give --user=<email>.');
            }

            $created = ApiTokens::create($user, "mcp-{$client}");
            $plainText = $created->plainTextToken;
            $token = ApiTokens::describe($created->accessToken) + ['value' => $plainText];
        }

        $data = McpConnect::forClient($client, $plainText) + ['token' => $token];

        if (! $this->wantsJson()) {
            $this->renderText($data);
        }

        return $this->respond(self::EXIT_OK, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderText(array $data): void
    {
        if ($data['token'] === null && in_array($data['client'], ['claude', 'codex'], true)) {
            $this->line('# Set the token first. Create one with php artisan rustybar:token:create --name=agent.');
            $this->line('export '.McpConnect::TOKEN_ENV.'=<token>');
        } elseif ($data['env'] !== null) {
            $this->line($data['env']);
        }

        if (isset($data['command'])) {
            $this->line($data['command']);
        }

        if (isset($data['config_toml'])) {
            $this->newLine();
            $this->line('# Or add this to ~/.codex/config.toml:');
            $this->line(rtrim($data['config_toml']));
        }

        if (isset($data['config'])) {
            if (isset($data['path'])) {
                $this->line("# {$data['path']}");
            }

            $this->line((string) json_encode($data['config'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        $this->newLine();
        $this->line('# The instance-admin server runs over stdio on the server:');
        $this->line($data['admin']['claude']);
    }
}
