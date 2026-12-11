<?php

namespace App\Console\Commands;

use App\Compat\CompatCommandException;
use Illuminate\Console\Command;

/**
 * The command scenario: the command throws, and Artisan reports it.
 */
class CompatFailCommand extends Command
{
    protected $signature = 'compat:fail';

    protected $description = 'Throw the exception of the command scenario';

    public function handle(): int
    {
        throw new CompatCommandException('compat laravel command failed');
    }
}
