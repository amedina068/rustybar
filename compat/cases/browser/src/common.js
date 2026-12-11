// The shared code of the browser pages. The driver opens
// /<sdk>.html#<config>, where <config> is base64url JSON with the DSN or the
// Rollbar token of one target. Each page sets window.compat:
//
//   compat.run(scenario, count)   throws `count` errors of one scenario
//   compat.flush()                waits until the SDK sent its queue

export const config = JSON.parse(atob(location.hash.slice(1).replace(/-/g, '+').replace(/_/g, '/')));

export const secretContext = {
  password: config.secrets.password,
  authorization: `Bearer ${config.secrets.token}`,
  cookie: `session=${config.secrets.cookie}`,
};

export const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

// The console and fetch breadcrumbs. The page makes them before the first error.
export async function makeBreadcrumbs() {
  console.log('compat console breadcrumb');
  await fetch('/compat-fetch');
}

// Each function name is a frame that the stacktrace check looks for.
export function compatUncaught(label) {
  throw new Error(`compat ${label} uncaught`);
}

export function compatRejection(label) {
  return new Error(`compat ${label} rejection`);
}

// Throws in a timer, so that the global error handler of the SDK gets it.
// The loop schedules all timers before it waits. Firefox puts the async
// callers of a timer in the stack, so a timer scheduled after an await has
// other frames, and the errors are then not equal.
export async function throwUncaught(label, count) {
  for (let i = 0; i < count; i++) {
    setTimeout(() => compatUncaught(label), i * 60);
  }
  await sleep(count * 60 + 200);
}

export async function rejectUnhandled(label, count) {
  for (let i = 0; i < count; i++) {
    Promise.reject(compatRejection(label));
    await sleep(60);
  }
}

// The rate-limit burst: one error each 0.5 s, so that the SDK reads the 429
// before it sends the next error.
async function burst(count) {
  for (let i = 0; i < count; i++) {
    setTimeout(() => compatUncaught('burst'), 0);
    await sleep(500);
  }
}

export function install(api) {
  window.compat = {
    ready: true,
    ...api,
    run: (scenario, count) => (scenario === 'burst' ? burst(count) : api.run(scenario, count)),
  };
}
