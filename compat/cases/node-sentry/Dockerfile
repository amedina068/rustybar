# The node-sentry case: Express with @sentry/node. The build context is
# compat/cases. COMPAT_LATEST=1 installs the latest SDK version.
FROM node:24.24.0-trixie-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY node-sentry/package.json node-sentry/package-lock.json ./
ARG COMPAT_LATEST=0
RUN npm ci --no-audit --no-fund \
    && if [ "$COMPAT_LATEST" = "1" ]; then npm install --no-audit --no-fund @sentry/node@latest express@latest; fi

COPY _shared/ /compat/_shared/
COPY _shared/node/ ./
COPY node-sentry/instrument.js node-sentry/app.js node-sentry/burst.js node-sentry/run.sh ./

CMD ["sh", "/app/run.sh"]
