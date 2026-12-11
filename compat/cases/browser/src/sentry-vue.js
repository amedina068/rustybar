// @sentry/vue on a Vue 3 app. The error of the vue scenario comes from a
// click handler of a component, so the Vue error handler of the SDK gets it.
import * as Sentry from '@sentry/vue';
import { createApp, h } from 'vue';

import { config, install, makeBreadcrumbs, rejectUnhandled, secretContext } from './common.js';

function compatVueHandler() {
  throw new Error('compat vue handler failed');
}

const app = createApp({
  render: () => h('button', { id: 'vue-throw', onClick: () => compatVueHandler() }, 'Throw'),
});

Sentry.init({
  app,
  dsn: config.dsn,
  environment: config.environment,
  release: config.release,
  debug: true,
  integrations: (defaults) => defaults.filter((integration) => integration.name !== 'Dedupe'),
});
Sentry.setUser({ id: 'compat-user-1', email: 'buyer@example.com' });
Sentry.setTag('compat_case', 'browser');
Sentry.setContext('compat_form', secretContext);
app.mount('#app');

install({
  async run(scenario, count) {
    // The driver clicks #vue-throw with Playwright after this step. A real
    // click has no async callers in the stack, so the 10 errors are equal.
    if (scenario === 'vue-breadcrumbs') {
      await makeBreadcrumbs();
    } else if (scenario === 'rejection') {
      await rejectUnhandled('vue', count);
    }
  },
  flush: () => Sentry.flush(5000),
});
