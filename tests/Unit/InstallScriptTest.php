<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs install.sh with --dry-run against a fake docker command. The fake
 * command records each call, so the test proves that a dry run changes
 * nothing. A second test runs shellcheck on the script, on the host or in
 * Docker.
 */
class InstallScriptTest extends TestCase
{
    private string $script;

    private string $temp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->script = dirname(__DIR__, 2).'/install.sh';
        $this->temp = sys_get_temp_dir().'/rustybar-install-test-'.bin2hex(random_bytes(4));
        mkdir($this->temp.'/bin', 0700, true);

        // The fake docker answers the read-only calls of the script. The
        // container and the image do not exist.
        file_put_contents($this->temp.'/bin/docker', <<<'SH'
            #!/usr/bin/env bash
            echo "$*" >> "$(dirname "$0")/../docker-calls"
            case "$*" in
                "info --format {{.ServerVersion}}") echo "27.3.1" ;;
                "compose version --short") echo "2.29.7" ;;
                "container inspect "* | "image inspect "*) exit 1 ;;
                *) exit 0 ;;
            esac
            SH);
        chmod($this->temp.'/bin/docker', 0755);
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->temp]))->run();

        parent::tearDown();
    }

    /**
     * @param  list<string>  $arguments
     * @param  array<string, string>  $env
     */
    private function install(array $arguments, array $env = []): Process
    {
        $process = new Process(['bash', $this->script, ...$arguments], null, $env + [
            'PATH' => $this->temp.'/bin:'.getenv('PATH'),
            'RUSTYBAR_LOG_FILE' => $this->temp.'/install.log',
            'RUSTYBAR_HTTP_PORT' => '48360',
            'APP_DOMAIN' => '',
            'NO_COLOR' => '1',
        ]);
        $process->setTimeout(60);
        $process->run();

        return $process;
    }

    /**
     * @return list<string>
     */
    private function dockerCalls(): array
    {
        $file = $this->temp.'/docker-calls';

        return is_file($file) ? explode("\n", trim((string) file_get_contents($file))) : [];
    }

    public function test_the_help_lists_the_options_and_the_variables(): void
    {
        $process = $this->install(['--help']);

        $this->assertSame(0, $process->getExitCode());
        foreach (['--domain=<host>', '--non-interactive', '--env-file=<path>', '--dry-run', 'RUSTYBAR_IMAGE', 'RUSTYBAR_VERSION', 'RUSTYBAR_HTTP_PORT'] as $option) {
            $this->assertStringContainsString($option, $process->getOutput());
        }
        $this->assertSame([], $this->dockerCalls());
    }

    public function test_a_dry_run_on_localhost_prints_the_docker_commands_and_changes_nothing(): void
    {
        $process = $this->install(['--dry-run', '--non-interactive']);
        $output = $process->getOutput();

        $this->assertSame(0, $process->getExitCode(), $output.$process->getErrorOutput());
        $this->assertStringContainsString('$ docker pull ghcr.io/amedina068/rustybar:latest', $output);
        $this->assertStringContainsString('$ docker volume create rustybar', $output);
        $this->assertStringContainsString(
            '$ docker run -d --name rustybar --restart unless-stopped -p 48360:8080 -v rustybar:/data -e APP_URL=http://localhost:48360 ghcr.io/amedina068/rustybar:latest',
            $output,
        );
        $this->assertStringContainsString('Dry run complete. The script changed nothing.', $output);
        $this->assertStringContainsString('Setup URL:  http://localhost:48360/setup?token=<token>', $output);

        // The dry run calls docker only to read.
        foreach ($this->dockerCalls() as $call) {
            $this->assertMatchesRegularExpression('/^(info|compose version|container inspect|image inspect|port) /', $call);
        }
    }

    public function test_a_dry_run_with_a_domain_publishes_the_https_ports(): void
    {
        $env = $this->temp.'/rustybar.env';
        file_put_contents($env, "MAIL_MAILER=log\n");

        $process = $this->install(['--dry-run', '--domain=Errors.Example.com', "--env-file={$env}"]);
        $output = $process->getOutput();

        $this->assertSame(0, $process->getExitCode(), $output.$process->getErrorOutput());
        $this->assertStringContainsString(
            "-p 80:80 -p 443:443 -p 443:443/udp -v rustybar:/data --env-file {$env} -e APP_DOMAIN=errors.example.com ghcr.io/amedina068/rustybar:latest",
            $output,
        );
        $this->assertStringContainsString('App:        https://errors.example.com', $output);
    }

    public function test_the_image_variables_change_the_image_and_the_names(): void
    {
        $process = $this->install(['--dry-run', '--non-interactive'], [
            'RUSTYBAR_IMAGE' => 'registry.example.com/rustybar',
            'RUSTYBAR_VERSION' => 'v0.1.0',
            'RUSTYBAR_CONTAINER' => 'errors',
            'RUSTYBAR_VOLUME' => 'errors-data',
        ]);

        $this->assertSame(0, $process->getExitCode());
        $this->assertStringContainsString(
            '$ docker run -d --name errors --restart unless-stopped -p 48360:8080 -v errors-data:/data -e APP_URL=http://localhost:48360 registry.example.com/rustybar:v0.1.0',
            $process->getOutput(),
        );
    }

    public function test_bad_input_stops_the_script_with_a_fix(): void
    {
        $unknown = $this->install(['--color']);
        $this->assertSame(1, $unknown->getExitCode());
        $this->assertStringContainsString('Unknown option: --color', $unknown->getErrorOutput());
        $this->assertStringContainsString('Fix:', $unknown->getErrorOutput());

        $domain = $this->install(['--dry-run', '--domain=not a domain']);
        $this->assertSame(1, $domain->getExitCode());
        $this->assertStringContainsString('is not a valid domain', $domain->getErrorOutput());
    }

    public function test_the_script_runs_nothing_before_the_last_line(): void
    {
        $lines = array_values(array_filter(
            explode("\n", (string) file_get_contents($this->script)),
            fn (string $line): bool => trim($line) !== '',
        ));

        $this->assertSame('main "$@"', end($lines));
        $this->assertTrue(is_executable($this->script), 'install.sh must be executable.');
    }

    public function test_shellcheck_finds_no_problem(): void
    {
        $finder = new ExecutableFinder;

        if ($finder->find('shellcheck') !== null) {
            $command = ['shellcheck', $this->script];
        } elseif ($finder->find('docker') !== null && (new Process(['docker', 'info']))->run() === 0) {
            $command = ['docker', 'run', '--rm', '-v', $this->script.':/mnt/install.sh:ro', 'koalaman/shellcheck:v0.10.0', '/mnt/install.sh'];
        } else {
            $this->markTestSkipped('Neither shellcheck nor Docker is available.');
        }

        $process = new Process($command);
        $process->setTimeout(180);
        $process->run();

        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    }
}
