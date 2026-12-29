/*
 * Shows publications inside other websites: see docs/embedding.md.
 *
 *   <a href="https://www.example.com/read/spring-issue" data-flipbook-publication>Spring issue</a>
 *   <script src="https://www.example.com/vendor/flipbook/embed.js" async></script>
 *
 * Without the script, the link leads to the publication. It needs nothing else,
 * and works where styles and scripts in the page are forbidden.
 */
(() => {
  // Written twice into the page, for two publications.
  if (window.flipbookKit) return;

  // Letters beyond ASCII are written like this, because the website may use another encoding.
  const CLOSE = { en: 'Close', ar: '\u0625\u063a\u0644\u0627\u0642' };
  const started = new WeakSet();
  /** Listens to one frame for as long as it is in the page. */
  const frames = new Map();

  /** The language of the page around the element, such as "ar" for "ar-EG". */
  const languageOf = (element) => (element.dataset.flipbookLanguage ?? element.closest('[lang]')?.lang ?? '').split('-')[0].toLowerCase();

  function addressOf(element, page) {
    const { flipbookPublication, flipbookPage, flipbookTheme, flipbookHide } = element.dataset;
    const url = new URL(flipbookPublication || element.href || element.querySelector('a')?.href || '', location.href);
    if (!/^https?:$/.test(url.protocol)) throw new Error('flipbook-kit: this is not the address of a publication.');
    const options = { embed: 1, origin: location.origin, lang: languageOf(element), theme: flipbookTheme, hide: flipbookHide?.replace(/\s/g, ''), page: page ?? flipbookPage };
    for (const [name, value] of Object.entries(options)) if (value) url.searchParams.set(name, value);
    return url;
  }

  /** @param onMessage told what the reader does, by its name without "flipbook:" */
  function makeFrame(element, page, onMessage) {
    const url = addressOf(element, page);
    const frame = document.createElement('iframe');
    frame.src = url.href;
    frame.title = element.dataset.flipbookTitle ?? (element.textContent.trim() || element.querySelector('img')?.alt || 'PDF');
    frame.allow = 'fullscreen; clipboard-write; web-share';
    frame.style.border = '0';
    frame.style.display = 'block';
    frame.style.width = '100%';
    frames.set(frame, { origin: url.origin, onMessage });
    return frame;
  }

  window.addEventListener('message', ({ source, origin, data }) => {
    if (typeof data?.type !== 'string' || !data.type.startsWith('flipbook:')) return;
    for (const [frame, known] of frames) {
      // Any page can send messages, so both have to be right.
      if (frame.contentWindow === source && known.origin === origin) known.onMessage(data.type.slice(9), data);
    }
  });

  function begin(element) {
    let frame = null;
    let dialog = null;
    let last;
    const say = (type, data) => {
      if (type === 'escape') return void dialog?.close();
      if (type === 'pages') last = data.pages?.[0];
      const { type: name, ...detail } = data;
      element.dispatchEvent(new CustomEvent(name, { bubbles: true, detail }));
    };
    const ask = (message) => frame?.contentWindow?.postMessage(message, frames.get(frame).origin);
    const drop = () => {
      frames.delete(frame);
      frame.remove();
      frame = null;
    };

    const open = () => {
      if (dialog) return;
      dialog = document.createElement('dialog');
      const close = document.createElement('button');
      const language = languageOf(element);
      close.type = 'button';
      close.textContent = '\u2715';
      close.setAttribute('aria-label', CLOSE[language] ?? CLOSE.en);
      close.lang = CLOSE[language] ? language : 'en';
      close.addEventListener('click', () => dialog.close());
      frame = makeFrame(element, last, say);
      dialog.setAttribute('aria-label', frame.title);
      // One by one, as a strict content policy allows nothing else.
      Object.assign(dialog.style, { boxSizing: 'border-box', position: 'fixed', inset: '0', width: '100%', height: '100%', maxWidth: 'none', maxHeight: 'none', margin: '0', padding: '0 8px 8px', border: '0', background: 'rgba(0, 0, 0, .85)', overflow: 'hidden' });
      Object.assign(close.style, { display: 'block', width: '44px', height: '44px', margin: '0', marginInlineStart: 'auto', padding: '0', border: '0', background: 'none', color: '#fff', font: '20px/1 sans-serif', cursor: 'pointer' });
      Object.assign(frame.style, { height: 'calc(100% - 44px)', borderRadius: '8px', background: '#fff' });
      dialog.append(close, frame);
      const before = document.documentElement.style.overflow;
      dialog.addEventListener('close', () => {
        // Also stops counting how long it is read.
        drop();
        dialog.remove();
        dialog = null;
        document.documentElement.style.overflow = before;
        element.focus();
        element.dispatchEvent(new CustomEvent('flipbook:close', { bubbles: true }));
      });
      document.body.append(dialog);
      document.documentElement.style.overflow = 'hidden';
      dialog.showModal();
    };

    if (element.dataset.flipbookMode === 'popup') {
      element.setAttribute('aria-haspopup', 'dialog');
      element.addEventListener('click', (event) => {
        // Whoever wants a new tab gets it.
        if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey) return;
        event.preventDefault();
        open();
      });
    } else {
      frame = makeFrame(element, undefined, say);
      frame.loading = 'lazy';
      const height = Number(element.dataset.flipbookHeight);
      Object.assign(frame.style, height > 0 ? { height: `${height}px` } : { aspectRatio: '3 / 2', minHeight: '420px', maxHeight: '90vh' });
      if (element.localName === 'a') {
        // A link cannot hold a frame.
        const place = document.createElement('div');
        for (const { name, value } of element.attributes) if (name !== 'href' && name !== 'target') place.setAttribute(name, value);
        element.replaceWith(place);
        element = place;
        started.add(place);
      }
      element.replaceChildren(frame);
    }
    element.flipbook = {
      goTo: (page) => ask({ type: 'flipbook:goTo', page }),
      next: () => ask({ type: 'flipbook:next' }),
      previous: () => ask({ type: 'flipbook:previous' }),
      open: () => { if (element.dataset.flipbookMode === 'popup') open(); },
      close: () => dialog?.close(),
    };
  }

  /** Call it again after adding more to the page. */
  function start(root = document) {
    for (const element of root.querySelectorAll('[data-flipbook-publication]')) {
      if (started.has(element)) continue;
      started.add(element);
      try {
        begin(element);
      } catch (error) {
        // The others still work.
        console.error(error);
      }
    }
  }

  window.flipbookKit = { start };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => start()); else start();
})();
