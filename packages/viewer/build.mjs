// Builds dist/: the viewer with page-flip inside, its styles, and PDF.js
// beside it, which is loaded only when a book is opened.
import { build } from 'esbuild';
import { cpSync, mkdirSync, rmSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';

const pdfjs = dirname(createRequire(import.meta.url).resolve('pdfjs-dist/package.json'));
rmSync('dist', { recursive: true, force: true });
mkdirSync('dist/pdfjs', { recursive: true });
await build({
  entryPoints: { flipbook: 'src/index.ts' },
  outdir: 'dist', outExtension: { '.js': '.mjs' },
  bundle: true, minify: true, sourcemap: false, format: 'esm', target: ['chrome110', 'firefox115', 'safari16.4'],
  legalComments: 'none',
  banner: { js: '/*! flipbook-kit, MIT. Contains page-flip by Nodlik, MIT. */' },
});
await build({ entryPoints: ['src/flipbook.css'], outdir: 'dist', minify: true, target: ['chrome110', 'firefox115', 'safari16.4'] });
// The "legacy" build also runs in browsers that are a few years old.
for (const name of ['pdf.min.mjs', 'pdf.worker.min.mjs']) cpSync(join(pdfjs, 'legacy/build', name), join('dist/pdfjs', name));
cpSync(join(pdfjs, 'LICENSE'), 'dist/pdfjs/LICENSE');
for (const folder of ['cmaps', 'iccs', 'standard_fonts', 'wasm']) cpSync(join(pdfjs, folder), join('dist/pdfjs', folder), { recursive: true });
