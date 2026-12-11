<?php

namespace Tests\Unit;

use App\Support\SdkSnippets;
use PHPUnit\Framework\TestCase;

class SdkSnippetsTest extends TestCase
{
    public function test_the_data_file_has_the_sdks_of_the_plan(): void
    {
        $ids = [];
        foreach (SdkSnippets::data()['groups'] as $group) {
            foreach ($group['snippets'] as $snippet) {
                $ids[] = $group['id'].'/'.$snippet['id'];
            }
        }

        $this->assertSame([
            'sentry/laravel', 'sentry/php', 'sentry/javascript', 'sentry/vue', 'sentry/react', 'sentry/node', 'sentry/python',
            'rollbar/rollbar-laravel', 'rollbar/rollbar-php', 'rollbar/rollbar-js', 'rollbar/rollbar-node', 'rollbar/rollbar-python',
        ], $ids);
    }

    public function test_each_placeholder_in_the_snippets_is_defined(): void
    {
        $json = (string) file_get_contents(SdkSnippets::path());
        preg_match_all('/\{\{([A-Z_]+)\}\}/', $json, $matches);

        $defined = array_keys(SdkSnippets::data()['placeholders']);

        $this->assertNotEmpty($matches[1]);
        $this->assertSame([], array_values(array_diff(array_unique($matches[1]), $defined)));
    }

    public function test_render_replaces_each_placeholder(): void
    {
        $values = [
            'DSN' => 'http://abc@localhost:8080/7',
            'ROLLBAR_TOKEN' => 'server-token',
            'ROLLBAR_CLIENT_TOKEN' => 'client-token',
            'ROLLBAR_ENDPOINT' => 'http://localhost:8080/api/1/',
            'ROLLBAR_ITEM_URL' => 'http://localhost:8080/api/1/item/',
            'ENVELOPE_URL' => 'http://localhost:8080/api/7/envelope/',
            'SENTRY_KEY' => 'abc',
        ];

        $rendered = SdkSnippets::render($values);
        $json = (string) json_encode($rendered);

        $this->assertStringNotContainsString('{{', $json);
        $this->assertSame('SENTRY_LARAVEL_DSN=http://abc@localhost:8080/7', $rendered['groups'][0]['snippets'][0]['steps'][1]['code']);
        $this->assertStringContainsString("'http://localhost:8080/api/7/envelope/'", $rendered['test_event']['code']);
        $this->assertStringContainsString('sentry_key=abc,', $rendered['test_event']['code']);
    }

    public function test_the_rollbar_laravel_snippet_adds_the_channel_to_the_log_stack(): void
    {
        // Without this step, the rollbar channel exists but Laravel does not
        // write to it, so no item reaches rustybar.
        $rollbar = array_values(array_filter(
            SdkSnippets::data()['groups'],
            fn (array $group): bool => $group['id'] === 'rollbar',
        ))[0];
        $snippet = $rollbar['snippets'][0];
        $code = implode("\n", array_column($snippet['steps'], 'code'));

        $this->assertSame('rollbar-laravel', $snippet['id']);
        $this->assertStringContainsString('LOG_STACK=single,rollbar', $code);
    }

    public function test_the_readme_shows_the_same_snippets_as_the_data_file(): void
    {
        $readme = (string) file_get_contents(dirname(__DIR__, 2).'/README.md');

        $this->assertStringContainsString(
            SdkSnippets::readmeBlock(),
            $readme,
            'The SDK snippets in README.md are not the same as resources/data/sdk-snippets.json. Run: php scripts/sync-readme-snippets.php',
        );
    }
}
