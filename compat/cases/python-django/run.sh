#!/bin/sh
# The python-django case: 10 equal checkout errors, then the rate-limit burst.
set -u
cd /app

python -c 'import sentry_sdk, importlib.metadata as m; print("COMPAT-VERSION: sentry-sdk", sentry_sdk.VERSION); print("COMPAT-VERSION: django", m.version("django"))'

python app.py 2>&1 &
server=$!
/compat/_shared/wait-http.sh http://127.0.0.1:8000/ || exit 1

/compat/_shared/send-checkout.sh http://127.0.0.1:8000/compat/checkout 10
sleep 1
python sentry_burst.py

kill "$server" 2>/dev/null
wait "$server" 2>/dev/null
exit 0
