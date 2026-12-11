// The rate-limit scenario. The token of a project key with a low rate limit
// gets COMPAT_BURST errors, one each 0.5 s, in one process. After the first
// 429, the SDK must send nothing until Retry-After is over.
import Rollbar from 'rollbar';

import { watchConsole } from './sdk-console.js';

const token = process.env.COMPAT_LIMITED_ROLLBAR_TOKEN;
if (!token) {
  console.log('No COMPAT_LIMITED_ROLLBAR_TOKEN. The burst does not run.');
  process.exit(0);
}
// A 429 is the expected result here, so the SDK log lines are not errors.
watchConsole({ prefix: 'SDK-LOG' });

const rollbar = new Rollbar({
  accessToken: token,
  endpoint: `${process.env.COMPAT_LIMITED_ROLLBAR_ENDPOINT}item/`,
  environment: process.env.COMPAT_ENVIRONMENT || 'compat',
  ignoreDuplicateErrors: false,
  verbose: true,
});

const count = Number(process.env.COMPAT_BURST || 6);
for (let i = 1; i <= count; i++) {
  rollbar.error(new Error(`compat burst ${i}`));
  await new Promise((resolve) => setTimeout(resolve, 500));
}
await new Promise((resolve) => rollbar.wait(resolve));
console.error(`burst: sent ${count} errors`);
