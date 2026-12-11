<?php

/**
 * The rate-limit scenario. The DSN of a project key with a low rate limit
 * gets COMPAT_BURST exceptions, one each 0.5 s, in one process. After the
 * first 429, the SDK must send nothing until Retry-After is over.
 */

require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../src/compat.php';

$dsn = (string) getenv('COMPAT_LIMITED_SENTRY_DSN');
if ($dsn === '') {
    echo "No COMPAT_LIMITED_SENTRY_DSN. The burst does not run.\n";
    exit(0);
}

// A 429 is the expected result here, so the SDK log lines are not errors.
\Sentry\init(compat_sentry_options($dsn, 'SDK-LOG'));

$count = (int) (getenv('COMPAT_BURST') ?: 6);
for ($i = 1; $i <= $count; $i++) {
    \Sentry\captureException(new CompatBurstException("compat burst {$i}"));
    \Sentry\flush();
    usleep(500_000);
}
echo "burst: sent {$count} exceptions\n";
