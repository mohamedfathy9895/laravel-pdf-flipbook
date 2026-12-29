// The viewer alone, without a server. Everything that it offers here also works
// in a page of your own: see docs/viewer.md.
import { read } from './flipbook/flipbook.js';

const magazines = await (await fetch('magazines.json')).json();
const name = new URLSearchParams(location.search).get('magazine');
const { file, ...options } = magazines.find((one) => one.file === `${name}.pdf`) ?? magazines[0];
for (const link of document.querySelectorAll('nav a')) {
  if (link.search === `?magazine=${file.replace('.pdf', '')}`) link.setAttribute('aria-current', 'page');
}
read(document.getElementById('book'), { ...options, pdf: file, resume: `demo:${file}` });
