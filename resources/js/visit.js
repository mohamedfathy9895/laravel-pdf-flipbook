// Tells the server which pages are read, and for how long: see docs/statistics.md.
// Nothing is stored in the browser.

const SECOND = 1000;
/** Seconds between reports. */
const EVERY = 15;
/** The first one comes soon, so that short visits are seen as well. */
const FIRST = 3;
/** Whoever does nothing for so many seconds has gone, or fell asleep. */
const IDLE = 300;
/** The server begins another visit after six hours. */
const LONGEST = 5.5 * 3600 * SECOND;
/** The most actions of a visit that the server takes. */
const ACTIONS = 200;

/** @param {{url: string, article: number|null}} options where to report to, and the article whose address was opened */
export function visit({ url, article }) {
  let book = null;
  let stopped = false;
  let used = Date.now();
  let report;
  let began;
  let changed;
  let timer;

  const begin = () => {
    // Known to nobody else, and gone with the page.
    const name = [...crypto.getRandomValues(new Uint8Array(16))].map((byte) => byte.toString(16).padStart(2, '0')).join('');
    report = { visit: name, article, referrer: document.referrer.slice(0, 2000), pages: {}, last: book?.pages[0] ?? 1, seconds: 0, actions: [], automated: navigator.webdriver === true };
    began = Date.now();
    changed = false;
  };
  begin();

  // Everything since the visit began, so that a report which is lost or sent twice does no harm.
  const send = async () => {
    if (stopped || !changed) return;
    changed = false;
    const { visit: name } = report;
    try {
      const answer = await fetch(url, {
        method: 'POST', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify(report),
      });
      if (answer.ok) {
        const { stop, over } = await answer.json();
        if (stop) stopped = true;
        if (over && name === report.visit) begin();
      } else if (answer.status === 429 || answer.status >= 500) changed = true;
      // The PDF was replaced, or is closed to this reader now.
      else stopped = true;
    } catch {
      changed = true;
    }
  };

  const tick = () => {
    if (document.visibilityState !== 'visible' || Date.now() - used > IDLE * SECOND) return;
    if (Date.now() - began > LONGEST) {
      void send();
      begin();
    }
    for (const page of book.pages) report.pages[page] = (report.pages[page] ?? 0) + 1;
    report.last = book.pages.at(-1);
    report.seconds++;
    changed = true;
    if (report.seconds === FIRST || report.seconds % EVERY === 0) void send();
  };

  return {
    /** For "onAction" of the viewer. */
    did: (kind, name) => {
      if (report.actions.length >= ACTIONS) return;
      report.actions.push([kind, name.slice(0, 200)]);
      // Sent with the next report.
      changed = true;
    },
    /** Counts from now on. */
    follow: (viewer) => {
      book = viewer;
      report.last = book.pages.at(-1);
      const awake = () => { used = Date.now(); };
      for (const kind of ['pointerdown', 'pointermove', 'keydown', 'wheel', 'scroll', 'touchstart']) {
        document.addEventListener(kind, awake, { passive: true, capture: true });
      }
      viewer.on('pages', awake);
      timer = setInterval(tick, SECOND);
      document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') void send(); });
      window.addEventListener('pagehide', () => void send());
    },
    /** The book is closed, but the page stays. */
    stop: () => {
      clearInterval(timer);
      void send();
      stopped = true;
    },
  };
}
