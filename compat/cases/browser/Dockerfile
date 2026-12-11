# The browser case: @sentry/browser, @sentry/vue, @sentry/react and rollbar.js
# in Chromium, Firefox and WebKit. The Playwright image has the three
# browsers. Its version must be the same as the playwright package. The build
# context is compat/cases. COMPAT_LATEST=1 installs the latest SDK versions.
FROM mcr.microsoft.com/playwright:v1.66.0-noble

WORKDIR /app
COPY browser/package.json browser/package-lock.json ./
ARG COMPAT_LATEST=0
RUN npm ci --no-audit --no-fund \
    && if [ "$COMPAT_LATEST" = "1" ]; then \
        npm install --no-audit --no-fund @sentry/browser@latest @sentry/vue@latest @sentry/react@latest rollbar@latest; \
    fi

COPY browser/src/ ./src/
COPY browser/build.mjs browser/driver.mjs ./
RUN node build.mjs

CMD ["node", "/app/driver.mjs"]
