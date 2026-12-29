// Builds dist/: the viewer with page-flip and uqr inside, its styles, and PDF.js
// beside it, which is loaded only when a book is opened. All scripts end in
// .js, because many web servers do not know .mjs and browsers then refuse it.
import { build } from 'esbuild';
import { cpSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';

const pdfjs = dirname(createRequire(import.meta.url).resolve('pdfjs-dist/package.json'));
const { version } = JSON.parse(readFileSync(join(pdfjs, 'package.json'), 'utf8'));
// page-flip writes its styles into the page when it is loaded, which a strict
// content policy refuses. What is needed of them is in flipbook.css.
const withoutStyles = {
  name: 'page-flip-without-styles',
  setup: ({ onLoad }) => onLoad({ filter: /page-flip\.(module|browser)\.js$/ }, ({ path }) => {
    const code = readFileSync(path, 'utf8');
    const contents = code.replace(/\}\("\.stf__parent \{(?:[^"\\]|\\.)*"\)/, '}("")');
    if (contents === code) throw new Error('The styles of page-flip were not found.');
    return { contents };
  }),
};
rmSync('dist', { recursive: true, force: true });
mkdirSync('dist/pdfjs', { recursive: true });
await build({
  entryPoints: { flipbook: 'src/index.ts' },
  outdir: 'dist',
  bundle: true, minify: true, sourcemap: false, format: 'esm', target: ['chrome110', 'firefox115', 'safari16.4'],
  legalComments: 'none', plugins: [withoutStyles], define: { PDFJS_VERSION: JSON.stringify(version) },
  banner: { js: '/*! pdf-flipbook-viewer, MIT. Contains page-flip by Nodlik and uqr by Anthony Fu, after Project Nayuki, both MIT: see NOTICES.md. */' },
});
await build({ entryPoints: ['src/flipbook.css'], outdir: 'dist', bundle: true, minify: true, target: ['chrome110', 'firefox115', 'safari16.4'] });
// The "legacy" build also runs in browsers that are a few years old.
for (const name of ['pdf.min', 'pdf.worker.min']) cpSync(join(pdfjs, 'legacy/build', `${name}.mjs`), join('dist/pdfjs', `${name}.js`));
cpSync('NOTICES.md', 'dist/NOTICES.md');
cpSync(join(pdfjs, 'LICENSE'), 'dist/pdfjs/LICENSE');
for (const folder of ['cmaps', 'iccs', 'standard_fonts', 'wasm']) cpSync(join(pdfjs, folder), join('dist/pdfjs', folder), { recursive: true });
