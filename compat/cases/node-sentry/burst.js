// The rate-limit scenario. run.sh starts it with instrument.js and the DSN
// of a project key with a low rate limit. It sends COMPAT_BURST errors, one
// each 0.5 s, in one process. After the first 429, the SDK must send nothing
// until Retry-After is over.
import * as Sentry from '@sentry/node';

class CompatBurstError extends Error {}

const count = Number(process.env.COMPAT_BURST || 6);
for (let i = 1; i <= count; i++) {
  Sentry.captureException(new CompatBurstError(`compat burst ${i}`));
  await Sentry.flush(5000);
  await new Promise((resolve) => setTimeout(resolve, 500));
}
console.error(`burst: sent ${count} errors`);
