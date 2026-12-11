"""A one-file Django app with sentry-sdk. POST /compat/checkout raises an
error that the Django integration of the SDK sends, with the request, the
user, a tag and a breadcrumb."""

import os
import sys

import sentry_sdk
from compat_logging import watch_logger
from django.conf import settings
from django.urls import path
from django.views.decorators.csrf import csrf_exempt

watch_logger("sentry_sdk.errors")
sentry_sdk.init(
    dsn=os.environ["COMPAT_SENTRY_DSN"],
    environment=os.environ.get("COMPAT_ENVIRONMENT", "compat"),
    release=os.environ.get("COMPAT_RELEASE", "python-django@1.0.0"),
    max_request_body_size="always",
)

settings.configure(
    DEBUG=False,
    ALLOWED_HOSTS=["*"],
    ROOT_URLCONF=__name__,
    SECRET_KEY="compat-only-not-a-secret",
    MIDDLEWARE=[],
    INSTALLED_APPS=[],
    DATABASES={},
)


class CompatCheckoutError(RuntimeError):
    pass


def compat_checkout():
    raise CompatCheckoutError("compat django checkout failed")


def index(request):
    from django.http import HttpResponse

    return HttpResponse("ok")


@csrf_exempt
def checkout(request):
    sentry_sdk.set_user({"id": "compat-user-1", "email": "buyer@example.com"})
    sentry_sdk.set_tag("compat_case", "python-django")
    sentry_sdk.add_breadcrumb(category="compat", message="compat breadcrumb")
    compat_checkout()


urlpatterns = [path("", index), path("compat/checkout", checkout)]

if __name__ == "__main__":
    from django.core.management import execute_from_command_line

    execute_from_command_line([sys.argv[0], "runserver", "127.0.0.1:8000", "--noreload"])
