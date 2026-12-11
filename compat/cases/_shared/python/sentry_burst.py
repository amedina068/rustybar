"""The rate-limit scenario of the sentry-sdk cases.

The DSN of a project key with a low rate limit gets COMPAT_BURST errors, one
each 0.5 s, in one process. After the first 429, the SDK must send nothing
until Retry-After is over.
"""

import os
import sys
import time

import sentry_sdk
from compat_logging import watch_logger


class CompatBurstError(RuntimeError):
    pass


def main() -> None:
    dsn = os.environ.get("COMPAT_LIMITED_SENTRY_DSN")
    if not dsn:
        print("No COMPAT_LIMITED_SENTRY_DSN. The burst does not run.")
        return
    # A 429 is the expected result here, so the SDK log lines are not errors.
    watch_logger("sentry_sdk.errors", prefix="SDK-LOG")
    sentry_sdk.init(dsn=dsn, environment=os.environ.get("COMPAT_ENVIRONMENT", "compat"))
    count = int(os.environ.get("COMPAT_BURST", "6"))
    for number in range(1, count + 1):
        try:
            raise CompatBurstError(f"compat burst {number}")
        except CompatBurstError:
            sentry_sdk.capture_exception()
        sentry_sdk.flush(timeout=5)
        time.sleep(0.5)
    print(f"burst: sent {count} errors", file=sys.stderr)


if __name__ == "__main__":
    main()
