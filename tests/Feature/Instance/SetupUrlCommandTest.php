<?php

namespace Tests\Feature\Instance;

use App\Models\User;
use App\Support\InstanceSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RunsJsonCommands;
use Tests\TestCase;

class SetupUrlCommandTest extends TestCase
{
    use RefreshDatabase, RunsJsonCommands;

    public function test_it_prints_the_setup_url_as_one_line(): void
    {
        $this->artisan('rustybar:setup-url')
            ->expectsOutput('http://localhost:8080/setup?token='.InstanceSetup::token())
            ->assertSuccessful();
    }

    public function test_the_json_output_has_the_url(): void
    {
        [$exitCode, $json] = $this->runJson('rustybar:setup-url');

        $this->assertSame(0, $exitCode);
        $this->assertTrue($json['data']['setup_needed']);
        $this->assertSame('http://localhost:8080/setup?token='.InstanceSetup::token(), $json['data']['url']);
    }

    public function test_it_prints_no_url_after_the_setup(): void
    {
        User::factory()->create();

        [$exitCode, $json] = $this->runJson('rustybar:setup-url');

        $this->assertSame(0, $exitCode);
        $this->assertFalse($json['data']['setup_needed']);
        $this->assertNull($json['data']['url']);
    }
}
