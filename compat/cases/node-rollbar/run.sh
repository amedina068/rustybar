#!/bin/sh
# The node-rollbar case: 10 equal checkout errors, then the rate-limit burst.
set -u
cd /app

node -e 'console.log("COMPAT-VERSION: rollbar " + require("./node_modules/rollbar/package.json").version)'

node app.js 2>&1 &
server=$!
/compat/_shared/wait-http.sh http://127.0.0.1:8000/ || exit 1

/compat/_shared/send-checkout.sh http://127.0.0.1:8000/compat/checkout 10
sleep 2
node burst.js

kill "$server" 2>/dev/null
wait "$server" 2>/dev/null
exit 0
