<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesJsonOutput;
use App\Support\InstanceSetup;
use Illuminate\Console\Command;

/**
 * Prints the URL of the web setup page while the instance has no account.
 *
 * The URL holds the setup token. The Docker image prints it to the log when
 * the container starts. The ready service reads the text output, so keep it
 * as one line with the URL.
 *
 * The boot script of the image runs `--rotate` on each start, before the web
 * server starts. Then a setup URL from an old log stops working.
 */
class SetupUrlCommand extends Command
{
    use WritesJsonOutput;

    protected $signature = 'rustybar:setup-url
        {--rotate : Make a new setup token first. Each old setup URL stops working}
        {--json : Write one JSON object to stdout}';

    protected $description = 'Print the URL of the setup page that creates the owner account';

    public function handle(): int
    {
        if ($this->option('rotate')) {
            InstanceSetup::rotate();
        }

        if (! InstanceSetup::isNeeded()) {
            $this->note('An account already exists. The setup page is closed.');

            return $this->respond(self::EXIT_OK, ['setup_needed' => false, 'url' => null]);
        }

        if (! $this->wantsJson()) {
            $this->line(InstanceSetup::url());
        }

        return $this->respond(self::EXIT_OK, ['setup_needed' => true, 'url' => InstanceSetup::url()]);
    }
}
