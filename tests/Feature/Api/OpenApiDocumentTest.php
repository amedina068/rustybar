<?php

namespace Tests\Feature\Api;

use App\Console\Commands\ExportOpenApiCommand;
use Dedoc\Scramble\Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * docs/api/openapi.yaml must match the API routes. After a change of the
 * API, run: php artisan rustybar:openapi
 */
class OpenApiDocumentTest extends TestCase
{
    use RefreshDatabase;

    private const TAGS = ['Projects', 'Issues', 'Events', 'Releases'];

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        return ExportOpenApiCommand::document(app(Generator::class));
    }

    public function test_the_committed_file_is_up_to_date(): void
    {
        $this->assertSame(
            ExportOpenApiCommand::toYaml($this->document()),
            (string) file_get_contents(base_path('docs/api/openapi.yaml')),
            'docs/api/openapi.yaml is old. Run: php artisan rustybar:openapi',
        );
    }

    public function test_each_api_route_is_in_the_document(): void
    {
        $document = $this->document();
        $documented = [];

        foreach ($document['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = strtoupper($method).' /api/v1'.$path;
            }
        }

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->flatMap(fn ($route) => collect($route->methods())->reject(fn ($method) => $method === 'HEAD')->map(fn ($method) => $method.' /'.$route->uri()))
            ->sort()->values()->all();

        sort($documented);

        $this->assertSame($routes, $documented);
    }

    public function test_the_document_requires_a_bearer_token_and_has_the_tags(): void
    {
        $document = $this->document();

        $this->assertSame('bearer', $document['components']['securitySchemes']['http']['scheme'] ?? null);
        $this->assertSame([['http' => []]], $document['security'] ?? null);
        $this->assertSame(self::TAGS, array_column($document['tags'], 'name'));
        $this->assertSame('https://rustybar.example.com/api/v1', $document['servers'][0]['url']);
    }

    public function test_each_operation_has_a_summary_a_description_and_the_error_responses(): void
    {
        foreach ($this->document()['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $name = strtoupper($method).' '.$path;
                $codes = array_map('strval', array_keys($operation['responses']));

                $this->assertNotEmpty($operation['summary'] ?? null, "{$name} has no summary.");
                $this->assertNotEmpty($operation['description'] ?? null, "{$name} has no description.");
                $this->assertCount(1, $operation['tags'] ?? [], "{$name} must have one tag.");
                $this->assertContains('401', $codes, "{$name} does not document 401.");
                $this->assertContains('403', $codes, "{$name} does not document 403.");
                $this->assertContains('429', $codes, "{$name} does not document 429.");

                if (str_contains($path, '{')) {
                    $this->assertContains('404', $codes, "{$name} does not document 404.");
                }
            }
        }
    }
}
