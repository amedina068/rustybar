// @sentry/vue on a Vue 3 app. The error of the vue scenario comes from a
// click handler of a component, so the Vue error handler of the SDK gets it.
import * as Sentry from '@sentry/vue';
import { createApp, h } from 'vue';

import { config, install, makeBreadcrumbs, rejectUnhandled, secretContext, sleep } from './common.js';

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
    if (scenario === 'vue') {
      await makeBreadcrumbs();
      // All clicks in one loop with no await, so that each error has the same
      // stack in Firefox (see throwUncaught in common.js).
      for (let i = 0; i < count; i++) {
        document.getElementById('vue-throw').click();
      }
      await sleep(300);
    } else if (scenario === 'rejection') {
      await rejectUnhandled('vue', count);
    }
  },
  flush: () => Sentry.flush(5000),
});
