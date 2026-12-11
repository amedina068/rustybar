#!/bin/sh
# The python-rollbar case: 10 equal checkout errors, then the rate-limit burst.
set -u
cd /app

python -c 'import importlib.metadata as m; print("COMPAT-VERSION: rollbar", m.version("rollbar")); print("COMPAT-VERSION: flask", m.version("flask"))'

python app.py 2>&1 &
server=$!
/compat/_shared/wait-http.sh http://127.0.0.1:8000/ || exit 1

/compat/_shared/send-checkout.sh http://127.0.0.1:8000/compat/checkout 10
python burst.py

kill "$server" 2>/dev/null
wait "$server" 2>/dev/null
exit 0
