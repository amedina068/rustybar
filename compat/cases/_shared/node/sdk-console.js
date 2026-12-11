// Shows the errors that an SDK writes to the console as SDK-ERROR lines. The
// orchestrator reads these lines. The Sentry debug logger writes
// "Sentry Logger [error]: ...". The Rollbar logger writes "Rollbar: ...".
// The patterns match the transport errors of @sentry/node 11 and rollbar 4.
//
//   import { watchConsole } from './sdk-console.js';
//   watchConsole({ prefix: 'SDK-ERROR' });

export function isSdkError(text) {
  return (
    /^Sentry Logger \[error\]/.test(text) ||
    /^Sentry Logger \[warn\]: Sentry responded with status code/.test(text) ||
    // Rollbar also writes each item with verbose: true. Only the transport errors count.
    /^Rollbar: (Error reporting|Received error|.*Api error|Could not)/.test(text)
  );
}

export function watchConsole({ prefix = 'SDK-ERROR' } = {}) {
  for (const method of ['error', 'warn', 'log']) {
    const original = console[method].bind(console);
    console[method] = (...args) => {
      const text = args.map((a) => (a instanceof Error ? a.message : typeof a === 'string' ? a : JSON.stringify(a))).join(' ');
      if (isSdkError(text)) {
        process.stdout.write(`${prefix}: ${text.replace(/\s+/g, ' ').slice(0, 400)}\n`);
      }
      original(...args);
    };
  }
}
