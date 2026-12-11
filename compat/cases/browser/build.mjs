// Bundles each page script of src/ with esbuild and writes one HTML page for
// each SDK to dist/. The bundles are not minified, so the stack frames keep
// the function names that the stacktrace check looks for.
import { mkdirSync, writeFileSync } from 'node:fs';

import { build } from 'esbuild';

export const pages = ['sentry-browser', 'sentry-vue', 'sentry-react', 'rollbar-js'];

mkdirSync('dist', { recursive: true });
for (const page of pages) {
  await build({
    entryPoints: [`src/${page}.js`],
    bundle: true,
    outfile: `dist/${page}.js`,
    format: 'iife',
    platform: 'browser',
    target: 'es2020',
    minify: false,
    logLevel: 'warning',
    define: {
      'process.env.NODE_ENV': '"production"',
      __VUE_OPTIONS_API__: 'true',
      __VUE_PROD_DEVTOOLS__: 'false',
      __VUE_PROD_HYDRATION_MISMATCH_DETAILS__: 'false',
    },
  });
  writeFileSync(
    `dist/${page}.html`,
    `<!doctype html><html><head><meta charset="utf-8"><title>${page}</title></head>` +
      `<body><div id="app"></div><script src="/${page}.js"></script></body></html>\n`,
  );
}
console.log(`build: ${pages.length} pages in dist/`);
