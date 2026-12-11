// An Express app with @sentry/node. POST /compat/checkout throws an error
// that the Express error handler of the SDK sends, with the request, the
// user, a tag and a breadcrumb. run.sh starts it after instrument.js.
import * as Sentry from '@sentry/node';
import express from 'express';

class CompatCheckoutError extends Error {
  constructor(message) {
    super(message);
    this.name = 'CompatCheckoutError';
  }
}

function compatCheckout() {
  throw new CompatCheckoutError('compat node checkout failed');
}

const app = express();
app.use(express.urlencoded({ extended: false }));

app.get('/', (req, res) => res.send('ok'));

app.post('/compat/checkout', () => {
  Sentry.setUser({ id: 'compat-user-1', email: 'buyer@example.com' });
  Sentry.setTag('compat_case', 'node-sentry');
  Sentry.addBreadcrumb({ category: 'compat', message: 'compat breadcrumb' });
  compatCheckout();
});

Sentry.setupExpressErrorHandler(app);
app.use((err, req, res, next) => {
  if (res.headersSent) {
    return next(err);
  }
  res.status(500).send('captured');
});

app.listen(8000, '127.0.0.1');
