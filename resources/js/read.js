// Starts the viewer on the reading page: see resources/views/read.blade.php.
// The files beside this one are loaded in the same version, so that a browser
// never mixes old and new ones.
const { ask: askFirst, read, fromServer } = await import(`./flipbook.js${new URL(import.meta.url).search}`);

/** A short link to the article or publication, or to a page of it. */
async function shorten({ url, article }, page, headers) {
  const { send } = await import(`./uploader.js${new URL(import.meta.url).search}`);
  return (await send({ url, headers }, 'POST', 'links', { article, page })).url;
}

const json = { headers: { Accept: 'application/json' } };

/** An answer of the server, or an error with a code that the viewer can explain. */
async function load(address, more) {
  const answer = await fetch(address, { ...json, ...more });
  if (!answer.ok) throw new Error(`The server answered with ${answer.status}.`);
  return answer.json();
}

/** Off, done by the server, or left to the viewer, which reads the PDF, when the server has no text. */
const choose = (address, work) => (address === false ? { value: false } : address ? { value: work } : {});

/** Whoever does not want to answer is not asked again for so many days. */
const DAYS = 7;

/** What this browser remembers. It may refuse to remember anything. */
const remember = (name, value) => {
  try {
    if (value) localStorage.setItem(name, value);
    return localStorage.getItem(name);
  } catch {
    return null;
  }
};

/** What the server wrote into the page. */
const given = (page) => JSON.parse(page.querySelector('[data-flipbook]').dataset.flipbook);

/**
 * @param pass proves that the form was sent, for browsers that keep no cookies of embedded pages
 * @param wanted the page to go on with after the form
 */
function start(root, all, pass = null, wanted = null) {
  const { source, text, search, words, reading, quotes, marks, share, statistics, form, page: first, embed, ...options } = all;
  const headers = pass ? { 'X-Flipbook-Pass': pass } : {};
  const asked = new URLSearchParams(location.search);
  const page = wanted ?? (Number(asked.get('page')) || first);
  let close = () => undefined;
  const tell = embed?.origin && window.parent !== window
    ? (type, detail) => window.parent.postMessage({ type: `flipbook:${type}`, ...detail }, embed.origin) : () => undefined;

  const questions = form && {
    ...form,
    onSkip: () => remember(`flipbook:form:${form.id}`, String(Date.now())),
    send: async (values) => {
      const answer = await fetch(form.url, {
        method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ ...values, article: form.article, page: reader?.viewer?.pages[0] ?? null }),
      });
      const told = await answer.json().catch(() => ({}));
      if (!answer.ok) throw Object.assign(new Error(`The server answered with ${answer.status}.`), { fields: told.errors });
      tell('form');
      if (!form.closed) return;
      // The same page once more, now with everything.
      const whole = await fetch(location.href, { headers: { 'X-Flipbook-Pass': told.pass } });
      if (!whole.ok) throw new Error(`The server answered with ${whole.status}.`);
      const next = given(new DOMParser().parseFromString(await whole.text(), 'text/html'));
      // Where the reader wanted to go on.
      const on = beyond ?? page;
      await close();
      start(root, { ...next, marks: on === page ? next.marks : [] }, told.pass, on);
    },
  };

  let reader = null;
  let beyond = null;
  if (source === null) {
    close = askFirst(root, { form: questions, cover: form.cover, title: options.title, language: options.language, theme: options.theme });
    return;
  }
  // Said no a short while ago.
  const skipped = form && !form.required && Date.now() - Number(remember(`flipbook:form:${form.id}`)) < DAYS * 86_400_000;
  const visit = statistics && startVisit?.(statistics);
  reader = read(root, {
    ...options, onAction: (kind, name) => { visit?.did(kind, name); tell('action', { kind }); }, page, pdf: fromServer(source), form: skipped ? undefined : questions ?? undefined,
    share: share && { ...share, short: (number) => shorten(share.short, number, headers) },
    marks: asked.has('page') ? [] : marks.map(([number, x, y, width, height]) => ({ page: number, x, y, width, height })),
    // Links that lead to a page mean that page.
    resume: page === 1 && !asked.has('page') && !marks.length ? options.resume : undefined,
    search: choose(search, (query, signal) => load(withQuery(search, 'q', query), { signal })).value,
    words: choose(words, async (number) => (await load(words.replace('{page}', number))).lines).value,
    ...(reading && { passage: (number) => load(reading.replace('{page}', number)) }),
    ...(quotes && { quote: async ({ page: number, first: from, last }) => {
      const { send } = await import(`./uploader.js${new URL(import.meta.url).search}`);
      return send({ url: quotes.url, headers }, 'POST', 'quotes', { version: quotes.version, page: number, first: from, last });
    } }),
    // The server reads Arabic better than the browser does.
    ...(text && { text: async (number) => {
      const answer = await fetch(text.replace('{page}', number), json).catch(() => null);
      return answer?.ok ? (await answer.json()).text : reader.viewer.text(number);
    } }),
  });
  close = () => {
    current = null;
    visit?.stop();
    return reader.destroy();
  };
  reader.ready.then((book) => {
    visit?.follow(book);
    tell('ready', { pageCount: book.pageCount, pages: book.pages });
    current = book;
    book.on('beyond', (number) => { beyond = number; });
    book.on('pages', ([seen]) => {
      beyond = null;
      tell('pages', { pages: book.pages });
      // So that a reload, or a copied address, opens the same page.
      const address = new URL(location.href);
      address.searchParams.delete('quote');
      if (seen === first) address.searchParams.delete('page'); else address.searchParams.set('page', seen);
      history.replaceState(history.state, '', address);
    });
  });
}

/** The open book, for the page around it. */
let current = null;

/** What the page around this one asks for: see embed.js. */
function listen(origin) {
  window.addEventListener('message', ({ source, origin: from, data }) => {
    if (source !== window.parent || from !== origin || !current) return;
    if (data?.type === 'flipbook:next') current.next();
    if (data?.type === 'flipbook:previous') current.previous();
    if (data?.type === 'flipbook:goTo' && Number.isInteger(data.page)) current.goTo(data.page);
  });
  // Pressed when nothing in here is open that it could close.
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !event.defaultPrevented && !document.fullscreenElement && !document.querySelector('dialog[open]')) window.parent.postMessage({ type: 'flipbook:escape' }, origin);
  });
}

function withQuery(address, name, value) {
  const made = new URL(address, location.href);
  made.searchParams.set(name, value);
  return made;
}

// Reading goes on without the statistics, for example when an ad blocker stops them.
const startVisit = await import(`./visit.js${new URL(import.meta.url).search}`).then((made) => made.visit, () => null);
for (const root of document.querySelectorAll('[data-flipbook]')) {
  const options = given(document);
  root.replaceChildren();
  if (options.embed?.origin) listen(options.embed.origin);
  start(root, options);
}
