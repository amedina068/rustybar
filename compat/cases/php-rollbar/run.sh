#!/bin/sh
# The php-rollbar case: 10 equal checkout errors, then the rate-limit burst.
set -u
cd /app

php -r 'require "vendor/autoload.php"; echo "COMPAT-VERSION: rollbar/rollbar ", \Composer\InstalledVersions::getPrettyVersion("rollbar/rollbar"), "\n";'

php -S 0.0.0.0:8000 -t public public/index.php 2>&1 &
server=$!
/compat/_shared/wait-http.sh http://127.0.0.1:8000/ || exit 1

/compat/_shared/send-checkout.sh http://127.0.0.1:8000/compat/checkout 10
php bin/burst.php

kill "$server" 2>/dev/null
wait "$server" 2>/dev/null
exit 0
