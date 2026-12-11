// @sentry/react on a React 19 app. The boundary scenario renders a component
// that throws inside Sentry.ErrorBoundary.
import * as Sentry from '@sentry/react';
import { createElement as h, useState } from 'react';
import { createRoot } from 'react-dom/client';

import { config, install, makeBreadcrumbs, rejectUnhandled, secretContext, sleep, throwUncaught } from './common.js';

Sentry.init({
  dsn: config.dsn,
  environment: config.environment,
  release: config.release,
  debug: true,
  integrations: (defaults) => defaults.filter((integration) => integration.name !== 'Dedupe'),
});
Sentry.setUser({ id: 'compat-user-1', email: 'buyer@example.com' });
Sentry.setTag('compat_case', 'browser');
Sentry.setContext('compat_form', secretContext);

function CompatBroken() {
  throw new Error('compat react render failed');
}

let showBroken = () => {};

function App() {
  const [broken, setBroken] = useState(false);
  showBroken = () => setBroken(true);
  return h(Sentry.ErrorBoundary, { fallback: h('p', null, 'fallback') }, broken ? h(CompatBroken) : h('p', null, 'ok'));
}

createRoot(document.getElementById('app')).render(h(App));

install({
  async run(scenario, count) {
    if (scenario === 'uncaught') {
      await makeBreadcrumbs();
      await throwUncaught('react', count);
    } else if (scenario === 'boundary') {
      showBroken();
      await sleep(200);
    } else if (scenario === 'rejection') {
      await rejectUnhandled('react', count);
    }
  },
  flush: () => Sentry.flush(5000),
});
