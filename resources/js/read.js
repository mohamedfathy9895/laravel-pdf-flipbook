// Starts the viewer on the reading page: see resources/views/read.blade.php.
// The files beside this one are loaded in the same version, so that a browser
// never mixes old and new ones.
const { read, fromServer } = await import(`./flipbook.js${new URL(import.meta.url).search}`);

/** A short link to the article or publication, or to a page of it. */
async function shorten({ url, article }, page) {
  const { send } = await import(`./uploader.js${new URL(import.meta.url).search}`);
  return (await send({ url }, 'POST', 'links', { article, page })).url;
}

for (const root of document.querySelectorAll('[data-flipbook]')) {
  const { source, text, share, page: start, ...options } = JSON.parse(root.dataset.flipbook);
  root.replaceChildren();
  const page = Number(new URLSearchParams(location.search).get('page')) || start;
  const reader = read(root, {
    ...options, page, pdf: fromServer(source),
    share: share && { ...share, short: (number) => shorten(share.short, number) },
    // The server reads Arabic better than the browser does.
    ...(text && { text: async (number) => {
      const answer = await fetch(text.replace('{page}', number), { headers: { Accept: 'application/json' } }).catch(() => null);
      return answer?.ok ? (await answer.json()).text : reader.viewer.text(number);
    } }),
  });
  reader.ready.then((book) => book.on('pages', ([first]) => {
    // So that a reload, or a copied address, opens the same page.
    const address = new URL(location.href);
    if (first === start) address.searchParams.delete('page'); else address.searchParams.set('page', first);
    history.replaceState(history.state, '', address);
  }));
}
