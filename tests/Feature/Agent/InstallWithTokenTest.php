<?php

namespace Tests\Feature\Agent;

use App\Models\User;
use App\Support\TokenAbilities;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\RunsJsonCommands;
use Tests\TestCase;

/**
 * The acceptance check of the agent stream: `rustybar:install
 * --with-token=agent --json` returns `created`, then `exists`, and a
 * `claude mcp add` line whose token lists the tools over HTTP.
 */
class InstallWithTokenTest extends TestCase
{
    use RefreshDatabase, RunsJsonCommands;

    private const OWNER = ['--name' => 'Olive Owner', '--email' => 'owner@example.com'];

    public function test_install_with_a_token_returns_created_then_exists_and_a_working_claude_line(): void
    {
        [$exit, $json] = $this->runJson('rustybar:install', self::OWNER + ['--with-token' => 'agent']);

        $this->assertSame(0, $exit);
        $this->assertSame('created', $json['data']['status']);
        $token = $json['data']['token'];
        $this->assertSame('agent', $token['name']);
        $this->assertSame(TokenAbilities::PRODUCT, $token['abilities']);

        $connect = $json['data']['connect'];
        $this->assertSame(['mcp_url', 'token_env', 'env', 'claude', 'codex'], array_keys($connect));
        $this->assertSame('http://localhost:8080/mcp', $connect['mcp_url']);
        $this->assertSame('export RUSTYBAR_TOKEN='.escapeshellarg($token['value']), $connect['env']);
        $this->assertSame('codex mcp add rustybar --url http://localhost:8080/mcp --bearer-token-env-var RUSTYBAR_TOKEN', $connect['codex']);

        $this->assertToolsListAnswersFor($connect['claude'], $token['value']);

        [$exit, $json] = $this->runJson('rustybar:install', self::OWNER + ['--with-token' => 'agent']);

        $this->assertSame(0, $exit);
        $this->assertSame('exists', $json['data']['status']);
        $this->assertSame(1, User::query()->count());
        $this->assertNotSame($token['value'], $json['data']['token']['value']);
        $this->assertToolsListAnswersFor($json['data']['connect']['claude'], $json['data']['token']['value']);
        $this->assertSame(2, PersonalAccessToken::query()->count());
    }

    public function test_install_without_a_token_returns_no_token_and_no_connect(): void
    {
        [, $json] = $this->runJson('rustybar:install', self::OWNER);

        $this->assertArrayNotHasKey('token', $json['data']);
        $this->assertArrayNotHasKey('connect', $json['data']);
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_an_empty_token_name_is_bad_input(): void
    {
        [$exit, $json] = $this->runJson('rustybar:install', self::OWNER + ['--with-token' => ' ']);

        $this->assertSame(2, $exit);
        $this->assertSame('invalid_token_name', $json['errors'][0]['code']);
    }

    public function test_the_text_output_shows_the_token_and_the_claude_line(): void
    {
        Artisan::call('rustybar:install', self::OWNER + ['--with-token' => 'agent', '--no-interaction' => true]);
        $output = Artisan::output();

        $this->assertStringContainsString('export RUSTYBAR_TOKEN=', $output);
        $this->assertStringContainsString('claude mcp add --transport http rustybar', $output);
    }

    /**
     * Runs the `claude mcp add` line the way Claude Code does: the URL is the
     * argument after the server name, and the header comes from --header with
     * the token from RUSTYBAR_TOKEN.
     */
    private function assertToolsListAnswersFor(string $claudeLine, string $token): void
    {
        $this->assertMatchesRegularExpression(
            '#^claude mcp add --transport http rustybar (\S+) --header "Authorization: Bearer \$\{RUSTYBAR_TOKEN\}"$#',
            $claudeLine,
        );
        preg_match('#rustybar (\S+) --header "([^:]+): (.+)"$#', $claudeLine, $match);
        $path = (string) parse_url($match[1], PHP_URL_PATH);
        $header = str_replace('${RUSTYBAR_TOKEN}', $token, $match[3]);

        $tools = $this->withHeader($match[2], $header)
            ->postJson($path, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertOk()
            ->json('result.tools');

        $names = array_column($tools, 'name');
        $this->assertContains('list-issues', $names);
        $this->assertContains('get-issue', $names);
        $this->assertContains('resolve-issue', $names);

        // Forget the user of this request, so the next request authenticates again.
        $this->app['auth']->forgetGuards();
    }
}
