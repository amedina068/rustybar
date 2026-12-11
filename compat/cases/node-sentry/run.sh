#!/bin/sh
# The node-sentry case: 10 equal checkout errors, then the rate-limit burst.
set -u
cd /app

node -e 'console.log("COMPAT-VERSION: @sentry/node " + require("./node_modules/@sentry/node/package.json").version)'

node --import ./instrument.js app.js 2>&1 &
server=$!
/compat/_shared/wait-http.sh http://127.0.0.1:8000/ || exit 1

/compat/_shared/send-checkout.sh http://127.0.0.1:8000/compat/checkout 10
sleep 2

if [ -n "${COMPAT_LIMITED_SENTRY_DSN:-}" ]; then
    # A 429 is the expected result here, so the SDK log lines are not errors.
    COMPAT_SENTRY_DSN="$COMPAT_LIMITED_SENTRY_DSN" COMPAT_SDK_PREFIX=SDK-LOG node --import ./instrument.js burst.js
fi

kill "$server" 2>/dev/null
wait "$server" 2>/dev/null
exit 0
