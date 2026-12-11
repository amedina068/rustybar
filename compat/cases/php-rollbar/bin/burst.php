<?php

/**
 * The rate-limit scenario. The token of a project key with a low rate limit
 * gets COMPAT_BURST exceptions, one each 0.5 s, in one process. After the
 * first 429, the SDK must send nothing until Retry-After is over.
 */

use Rollbar\Payload\Level;
use Rollbar\Rollbar;

require __DIR__.'/../vendor/autoload.php';
require __DIR__.'/../src/compat.php';

$token = (string) getenv('COMPAT_LIMITED_ROLLBAR_TOKEN');
if ($token === '') {
    echo "No COMPAT_LIMITED_ROLLBAR_TOKEN. The burst does not run.\n";
    exit(0);
}

// A 429 is the expected result here, so the SDK log lines are not errors.
Rollbar::init(compat_rollbar_config($token, (string) getenv('COMPAT_LIMITED_ROLLBAR_ENDPOINT'), 'SDK-LOG'), false, false, false);

$count = (int) (getenv('COMPAT_BURST') ?: 6);
for ($i = 1; $i <= $count; $i++) {
    Rollbar::report(Level::ERROR, new CompatBurstException("compat burst {$i}"));
    usleep(500_000);
}
echo "burst: sent {$count} exceptions\n";
