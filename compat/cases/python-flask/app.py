"""A Flask app with sentry-sdk. POST /compat/checkout raises an error that
the Flask integration of the SDK sends, with the request, the user, a tag and
a breadcrumb."""

import os

import sentry_sdk
from compat_logging import watch_logger
from flask import Flask

watch_logger("sentry_sdk.errors")
sentry_sdk.init(
    dsn=os.environ["COMPAT_SENTRY_DSN"],
    environment=os.environ.get("COMPAT_ENVIRONMENT", "compat"),
    release=os.environ.get("COMPAT_RELEASE", "python-flask@1.0.0"),
    max_request_body_size="always",
)

app = Flask(__name__)


class CompatCheckoutError(RuntimeError):
    pass


def compat_checkout():
    raise CompatCheckoutError("compat flask checkout failed")


@app.get("/")
def index():
    return "ok"


@app.post("/compat/checkout")
def checkout():
    sentry_sdk.set_user({"id": "compat-user-1", "email": "buyer@example.com"})
    sentry_sdk.set_tag("compat_case", "python-flask")
    sentry_sdk.add_breadcrumb(category="compat", message="compat breadcrumb")
    compat_checkout()


if __name__ == "__main__":
    app.run(host="127.0.0.1", port=8000, threaded=True)
