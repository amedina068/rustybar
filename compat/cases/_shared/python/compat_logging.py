"""Shows the warnings and errors of an SDK logger on stdout.

The orchestrator reads the lines that start with SDK-ERROR. A case that
expects errors (the rate-limit burst) uses the prefix SDK-LOG.
"""

import logging


class _PrintHandler(logging.Handler):
    def __init__(self, prefix: str):
        super().__init__(logging.WARNING)
        self.prefix = prefix

    def emit(self, record: logging.LogRecord) -> None:
        message = " ".join(record.getMessage().split())
        print(f"{self.prefix}: [{record.levelname.lower()}] {message[:400]}", flush=True)


def watch_logger(name: str, prefix: str = "SDK-ERROR") -> None:
    logger = logging.getLogger(name)
    logger.addHandler(_PrintHandler(prefix))
    if logger.level == logging.NOTSET or logger.level > logging.WARNING:
        logger.setLevel(logging.WARNING)
