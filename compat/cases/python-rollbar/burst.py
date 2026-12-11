"""The rate-limit scenario of pyrollbar.

The token of a project key with a low rate limit gets COMPAT_BURST errors,
one each 0.5 s, in one process. After the first 429, the SDK must send
nothing until Retry-After is over.
"""

import os
import sys
import time

import rollbar
from compat_logging import watch_logger


class CompatBurstError(RuntimeError):
    pass


def main() -> None:
    token = os.environ.get("COMPAT_LIMITED_ROLLBAR_TOKEN")
    if not token:
        print("No COMPAT_LIMITED_ROLLBAR_TOKEN. The burst does not run.")
        return
    # A 429 is the expected result here, so the SDK log lines are not errors.
    watch_logger("rollbar", prefix="SDK-LOG")
    rollbar.init(
        token,
        environment=os.environ.get("COMPAT_ENVIRONMENT", "compat"),
        endpoint=os.environ["COMPAT_LIMITED_ROLLBAR_ENDPOINT"],
        handler="blocking",
        allow_logging_basic_config=False,
    )
    count = int(os.environ.get("COMPAT_BURST", "6"))
    for number in range(1, count + 1):
        try:
            raise CompatBurstError(f"compat burst {number}")
        except CompatBurstError:
            rollbar.report_exc_info()
        time.sleep(0.5)
    print(f"burst: sent {count} errors", file=sys.stderr)


if __name__ == "__main__":
    main()
