# The node-rollbar case: Express with the rollbar package. The build context
# is compat/cases. COMPAT_LATEST=1 installs the latest SDK version.
FROM node:24.24.0-trixie-slim

RUN apt-get update \
    && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY node-rollbar/package.json node-rollbar/package-lock.json ./
ARG COMPAT_LATEST=0
RUN npm ci --no-audit --no-fund \
    && if [ "$COMPAT_LATEST" = "1" ]; then npm install --no-audit --no-fund rollbar@latest express@latest; fi

COPY _shared/ /compat/_shared/
COPY _shared/node/ ./
COPY node-rollbar/app.js node-rollbar/burst.js node-rollbar/run.sh ./

CMD ["sh", "/app/run.sh"]
