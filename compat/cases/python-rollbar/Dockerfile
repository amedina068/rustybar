# The python-rollbar case: Flask with pyrollbar. The build context is
# compat/cases. COMPAT_LATEST=1 installs the latest SDK version.
FROM python:3.13.18-slim-trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY python-rollbar/requirements.txt ./
ARG COMPAT_LATEST=0
RUN pip install --no-cache-dir --root-user-action=ignore -r requirements.txt \
    && if [ "$COMPAT_LATEST" = "1" ]; then pip install --no-cache-dir --root-user-action=ignore -U rollbar flask; fi

COPY _shared/ /compat/_shared/
COPY _shared/python/ ./
COPY python-rollbar/app.py python-rollbar/burst.py python-rollbar/run.sh ./

ENV PYTHONUNBUFFERED=1
CMD ["sh", "/app/run.sh"]
