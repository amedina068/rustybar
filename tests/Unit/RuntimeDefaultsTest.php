<?php

namespace Tests\Unit;

use App\Support\RuntimeDefaults;
use PHPUnit\Framework\TestCase;

class RuntimeDefaultsTest extends TestCase
{
    public function test_the_app_url_comes_from_app_url_then_app_domain_then_the_default(): void
    {
        $this->assertSame('https://errors.example.com', RuntimeDefaults::appUrl('https://errors.example.com', 'other.example.com'));
        $this->assertSame('https://errors.example.com', RuntimeDefaults::appUrl(null, ' Errors.Example.com '));
        $this->assertSame('http://localhost:8080', RuntimeDefaults::appUrl(null, null));
        $this->assertSame('http://localhost:8080', RuntimeDefaults::appUrl('', ''));
    }

    public function test_the_app_key_comes_from_app_key_then_the_key_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'key');
        file_put_contents($file, "base64:from-file\n");

        $this->assertSame('base64:from-env', RuntimeDefaults::appKey('base64:from-env', $file));
        $this->assertSame('base64:from-file', RuntimeDefaults::appKey(null, $file));
        $this->assertNull(RuntimeDefaults::appKey(null, '/no/such/file'));
        $this->assertNull(RuntimeDefaults::appKey(null, null));

        unlink($file);
    }

    public function test_the_session_cookie_is_secure_for_an_https_url(): void
    {
        $this->assertTrue(RuntimeDefaults::secureCookie(null, 'https://errors.example.com'));
        $this->assertFalse(RuntimeDefaults::secureCookie(null, 'http://localhost:8080'));
        $this->assertFalse(RuntimeDefaults::secureCookie('false', 'https://errors.example.com'));
        $this->assertTrue(RuntimeDefaults::secureCookie('true', 'http://localhost:8080'));
    }
}
