// Starts the viewer on the reading page: see resources/views/read.blade.php.
// The files beside this one are loaded in the same version, so that a browser
// never mixes old and new ones.
const { read, fromServer } = await import(`./flipbook.js${new URL(import.meta.url).search}`);

/** A short link to the article or publication, or to a page of it. */
async function shorten({ url, article }, page) {
  const { send } = await import(`./uploader.js${new URL(import.meta.url).search}`);
  return (await send({ url }, 'POST', 'links', { article, page })).url;
}

const json = { headers: { Accept: 'application/json' } };

/** An answer of the server, or an error with a code that the viewer can explain. */
async function ask(address, more) {
  const answer = await fetch(address, { ...json, ...more });
  if (!answer.ok) throw new Error(`The server answered with ${answer.status}.`);
  return answer.json();
}

/** Off, done by the server, or left to the viewer, which reads the PDF, when the server has no text. */
const choose = (address, work) => (address === false ? { value: false } : address ? { value: work } : {});

for (const root of document.querySelectorAll('[data-flipbook]')) {
  const { source, text, search, words, reading, quotes, marks, share, statistics, page: start, ...options } = JSON.parse(root.dataset.flipbook);
  root.replaceChildren();
  const given = new URLSearchParams(location.search);
  const page = Number(given.get('page')) || start;
  const visit = statistics && (await import(`./visit.js${new URL(import.meta.url).search}`)).visit(statistics);
  const reader = read(root, {
    ...options, onAction: visit?.did, page, pdf: fromServer(source),
    share: share && { ...share, short: (number) => shorten(share.short, number) },
    marks: given.has('page') ? [] : marks.map(([number, x, y, width, height]) => ({ page: number, x, y, width, height })),
    // Links that lead to a page mean that page.
    resume: start === 1 && !given.has('page') && !marks.length ? options.resume : undefined,
    search: choose(search, (query, signal) => ask(`${search}?q=${encodeURIComponent(query)}`, { signal })).value,
    words: choose(words, async (number) => (await ask(words.replace('{page}', number))).lines).value,
    ...(reading && { passage: (number) => ask(reading.replace('{page}', number)) }),
    ...(quotes && { quote: async ({ page: number, first, last }) => {
      const { send } = await import(`./uploader.js${new URL(import.meta.url).search}`);
      return send({ url: quotes.url }, 'POST', 'quotes', { version: quotes.version, page: number, first, last });
    } }),
    // The server reads Arabic better than the browser does.
    ...(text && { text: async (number) => {
      const answer = await fetch(text.replace('{page}', number), json).catch(() => null);
      return answer?.ok ? (await answer.json()).text : reader.viewer.text(number);
    } }),
  });
  reader.ready.then((book) => visit?.follow(book));
  reader.ready.then((book) => book.on('pages', ([first]) => {
    // So that a reload, or a copied address, opens the same page.
    const address = new URL(location.href);
    address.searchParams.delete('quote');
    if (first === start) address.searchParams.delete('page'); else address.searchParams.set('page', first);
    history.replaceState(history.state, '', address);
  }));
}
