<?php

namespace Tests\Feature\Auth;

use App\Actions\Organizations\InviteMember;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The bundled Caddy sends each request from 127.0.0.1 with X-Forwarded-For.
 * The app trusts that proxy, so the IP-keyed limits see the client. A
 * forged Host header never reaches a link in an email.
 */
class ProxyAndHostTest extends TestCase
{
    use RefreshDatabase;

    private function failLogin(string $email, string $remoteAddress, string $forwardedFor): int
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddress])
            ->withHeader('X-Forwarded-For', $forwardedFor)
            ->post('/login', ['email' => $email, 'password' => 'wrong-password'])
            ->getStatusCode();
    }

    public function test_the_login_limit_of_one_client_behind_the_proxy_does_not_lock_out_another_client(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->failLogin($user->email, '127.0.0.1', '203.0.113.10');
        }

        $this->assertSame(429, $this->failLogin($user->email, '127.0.0.1', '203.0.113.10'));
        $this->assertNotSame(429, $this->failLogin($user->email, '127.0.0.1', '198.51.100.20'));
    }

    public function test_x_forwarded_for_from_an_untrusted_address_is_ignored(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->failLogin($user->email, '198.51.100.7', "203.0.113.{$i}");
        }

        // A new forged value does not give the attacker a new limit.
        $this->assertSame(429, $this->failLogin($user->email, '198.51.100.7', '203.0.113.99'));
    }

    public function test_trusted_proxies_comes_from_the_environment(): void
    {
        config(['rustybar.trusted_proxies' => ['172.16.0.0/12']]);
        Route::get('/_test/ip', fn () => request()->ip())->middleware('web');

        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.1'])
            ->withHeader('X-Forwarded-For', '203.0.113.10')
            ->get('/_test/ip')
            ->assertSee('203.0.113.10');
    }

    public function test_a_forged_host_is_refused(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $response = $this->post('http://evil.example.com/forgot-password', ['email' => $user->email]);

        $response->assertBadRequest();
        Notification::assertNothingSent();
    }

    public function test_the_reset_link_uses_app_url_and_not_the_host_of_the_request(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        // 127.0.0.1 is a trusted host (the health check uses it), but the
        // link must still use APP_URL.
        $this->post('http://127.0.0.1:9999/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            $this->assertStringStartsWith('http://localhost:8080/reset-password/', $url);

            return true;
        });
    }

    public function test_forwarded_headers_from_the_proxy_do_not_change_the_links(): void
    {
        Route::get('/_test/links', fn () => route('login').' '.app(InviteMember::class)->handle(Organization::factory()->create(), 'new@example.com', Organization::ROLE_MEMBER, null)['url'])->middleware('web');

        $this->withHeader('X-Forwarded-Proto', 'https')
            ->withHeader('X-Forwarded-Port', '8443')
            ->get('http://127.0.0.1/_test/links')
            ->assertSee('http://localhost:8080/login http://localhost:8080/invitations/', false);

        // A forwarded host is checked like the Host header.
        $this->withHeader('X-Forwarded-Host', 'evil.example.com')
            ->get('http://127.0.0.1/_test/links')
            ->assertBadRequest();
    }
}
