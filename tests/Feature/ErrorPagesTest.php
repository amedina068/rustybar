<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function pages(): array
    {
        return [
            '401' => [401, 'Log in to see this page', 'Log in'],
            '403' => [403, 'You do not have access to this page', 'Go to the dashboard'],
            '404' => [404, 'We cannot find this page', 'Go to the dashboard'],
            '419' => [419, 'This page expired', 'Reload the page'],
            '429' => [429, 'Too many requests', 'Wait one minute'],
            '500' => [500, 'The server had an error', 'php artisan rustybar:doctor'],
            '503' => [503, 'rustybar is not available now', 'Try again in a few minutes'],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_error_page_says_what_happened_and_what_to_do(int $status, string $title, string $action): void
    {
        $html = view("errors.{$status}")->render();

        $this->assertStringContainsString($title, $html);
        $this->assertStringContainsString($action, $html);
        $this->assertStringContainsString('rustybar', $html);
        $this->assertStringContainsString((string) $status, $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex">', $html);
    }

    public function test_a_missing_page_shows_the_rustybar_404_page(): void
    {
        config(['app.debug' => false]);
        User::factory()->create();

        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertSee('We cannot find this page')
            ->assertSee('href="/"', false);
    }

    public function test_a_server_error_shows_the_rustybar_500_page_without_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/_test/boom', fn () => throw new RuntimeException('secret detail'));

        $this->get('/_test/boom')
            ->assertStatus(500)
            ->assertSee('The server had an error')
            ->assertDontSee('secret detail');
    }

    public function test_the_error_pages_load_no_build_assets_and_no_outside_fonts(): void
    {
        // An error page must render when the frontend build is missing.
        foreach (array_keys(self::pages()) as $status) {
            $html = view("errors.{$status}")->render();

            $this->assertStringNotContainsString('/build/', $html);
            $this->assertStringNotContainsString('fonts.', $html);
        }
    }

    public function test_the_error_pages_have_a_dark_theme(): void
    {
        $html = view('errors.404')->render();

        $this->assertStringContainsString('prefers-color-scheme: dark', $html);
    }
}
