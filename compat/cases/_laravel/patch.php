<?php

/**
 * Adds the compat routes, the schedule and the SDK setup to a new
 * laravel/laravel skeleton. The Dockerfile of each Laravel case runs it in
 * /app after `composer install`:
 *
 *   php patch.php sentry    sentry/sentry-laravel: Integration::handles()
 *   php patch.php rollbar   rollbar/rollbar-laravel: the rollbar log channel
 *
 * These are the changes that the install guides of the two SDKs ask for. The
 * script stops with exit code 1 when the skeleton has not the expected text.
 */
$sdk = $argv[1] ?? '';
if (! in_array($sdk, ['sentry', 'rollbar'], true)) {
    fwrite(STDERR, "Usage: php patch.php sentry|rollbar\n");
    exit(1);
}

function insert_after(string $file, string $search, string $insert): void
{
    $text = (string) file_get_contents($file);
    if (substr_count($text, $search) !== 1) {
        fwrite(STDERR, "patch.php: {$file} does not have the text {$search} one time.\n");
        exit(1);
    }
    file_put_contents($file, str_replace($search, $search.$insert, $text));
}

// The checkout route takes a form POST with no CSRF token.
insert_after(
    'bootstrap/app.php',
    '->withMiddleware(function (Middleware $middleware): void {',
    "\n        \$middleware->validateCsrfTokens(except: ['compat/*']);",
);

if ($sdk === 'sentry') {
    insert_after(
        'bootstrap/app.php',
        '->withExceptions(function (Exceptions $exceptions): void {',
        "\n        \\Sentry\\Laravel\\Integration::handles(\$exceptions);",
    );
}

if ($sdk === 'rollbar') {
    insert_after('config/logging.php', "'channels' => [", "\n\n        'rollbar' => require __DIR__.'/compat-rollbar.php',\n");
}

file_put_contents(
    'routes/web.php',
    "\nRoute::post('/compat/checkout', [\\App\\Http\\Controllers\\CompatController::class, 'checkout']);\n",
    FILE_APPEND,
);
file_put_contents(
    'routes/console.php',
    "\n\\Illuminate\\Support\\Facades\\Schedule::call(new \\App\\Compat\\CompatScheduledTask)->everyMinute()->name('compat-scheduled-task');\n",
    FILE_APPEND,
);

echo "patch.php: the skeleton has the compat routes and the {$sdk} setup.\n";
