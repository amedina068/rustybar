# The python-flask case: Flask with sentry-sdk. The build context is
# compat/cases. COMPAT_LATEST=1 installs the latest SDK version.
FROM python:3.13.18-slim-trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY python-flask/requirements.txt ./
ARG COMPAT_LATEST=0
RUN pip install --no-cache-dir --root-user-action=ignore -r requirements.txt \
    && if [ "$COMPAT_LATEST" = "1" ]; then pip install --no-cache-dir --root-user-action=ignore -U 'sentry-sdk[flask]' flask; fi

COPY _shared/ /compat/_shared/
COPY _shared/python/ ./
COPY python-flask/app.py python-flask/run.sh ./

ENV PYTHONUNBUFFERED=1
CMD ["sh", "/app/run.sh"]
