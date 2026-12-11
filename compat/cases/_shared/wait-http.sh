#!/bin/sh
# Waits until a URL answers (any HTTP status). Stops the case after 60 s.
#
#   wait-http.sh <url>
set -u
i=0
until curl -s -o /dev/null --max-time 2 "$1"; do
    i=$((i + 1))
    if [ "$i" -ge 120 ]; then
        echo "COMPAT-FAIL: the app did not answer on $1 after 60 s."
        exit 1
    fi
    sleep 0.5
done
