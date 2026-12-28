export interface Link {
  /** Where the PDF is. */
  url: string;
  /** For how many seconds from now, when not for ever. */
  expires_in?: number | null;
  /**
   * Width and height of every page as it is seen, if known. Without them the
   * viewer has to look in many places of the PDF before it shows the first page.
   */
  pages?: [width: number, height: number][] | null;
}

/** An address of the PDF, or a function that asks for one. It is asked again when the link runs out. */
export type Pdf = string | (() => Promise<Link>);

export class FlipbookError extends Error {
  readonly code: string;

  /** @param code "network", "refused", "missing", "changed", "damaged" or "protected" */
  constructor(code: string, message = code) {
    super(message);
    this.name = 'FlipbookError';
    this.code = code;
  }
}

export interface SourceOptions {
  /** Told once when reading stalls, and once when it goes on. */
  onStall?: (stalled: boolean) => void;
  /** The first pause after a failure, in milliseconds. */
  pause?: number;
  /** Tries for the very first request. Later ones go on until the book is closed. */
  tries?: number;
  signal?: AbortSignal | undefined;
}

const LONGEST_PAUSE = 15_000;
/** Links are renewed this long before they run out, or after 80% of a short life. */
const MARGIN = 30_000;

/** For the address `versions/{id}/source` of the Laravel package. */
export const fromServer = (address: string, init?: RequestInit) => async (): Promise<Link> => {
  const response = await fetch(address, { headers: { Accept: 'application/json' }, cache: 'no-store', ...init });
  if (!response.ok) throw failure(response.status);
  return await response.json() as Link;
};

function failure(status: number): FlipbookError {
  // The server of the package says so when somebody still has the old PDF open.
  if (status === 410) return new FlipbookError('changed', 'The PDF was replaced while it was read.');
  if (status === 404) return new FlipbookError('missing', `The PDF was not found (${status}).`);
  if (status >= 500 || status === 408 || status === 429) return new FlipbookError('network', `The server answered ${status}.`);
  return new FlipbookError('refused', `The server refused the PDF (${status}).`);
}

/** Reads a PDF in ranges. Lost connections are waited out and links renewed. */
export class Source {
  /** The size of the whole file, once start() is done. */
  size = 0;
  /** From the first link that has them. */
  pages: Link['pages'] = null;
  readonly #pdf: Pdf;
  readonly #options: SourceOptions;
  readonly #closed = new AbortController();
  #link: Promise<Link> | null = null;
  #renewAt = Infinity;
  #stalled = 0;

  constructor(pdf: Pdf, options: SourceOptions = {}) {
    this.#pdf = pdf;
    this.#options = options;
    options.signal?.addEventListener('abort', () => this.close(), { signal: this.#closed.signal });
    if (options.signal?.aborted) this.close();
  }

  /**
   * The beginning of the file, or all of it when the server knows no ranges.
   * Asking for a range is more reliable than looking for Accept-Ranges, which
   * some CDNs leave out.
   */
  async start(bytes: number): Promise<Uint8Array> {
    const { data, size } = await this.#keepTrying(() => this.#fetch(0, bytes), this.#options.tries ?? 4);
    this.size = size;
    return data;
  }

  /** The bytes from `begin` up to, not including, `end`. */
  async read(begin: number, end: number): Promise<Uint8Array> {
    const { data, size } = await this.#keepTrying(() => this.#fetch(begin, end), Infinity);
    if (size !== this.size) throw new FlipbookError('changed', 'The PDF was replaced while it was read.');
    return data;
  }

  close(): void {
    this.#closed.abort();
  }

  async #fetch(begin: number, end: number): Promise<{ data: Uint8Array; size: number }> {
    for (let renewed = false; ; renewed = true) {
      const link = this.#current();
      const { url, pages } = await link;
      this.pages ??= pages ?? null;
      const response = await fetch(url, { headers: { Range: `bytes=${begin}-${end - 1}` }, signal: this.#closed.signal });
      if (response.status === 206) {
        const range = /bytes (\d+)-\d+\/(\d+)/.exec(response.headers.get('Content-Range') ?? '');
        const data = new Uint8Array(await response.arrayBuffer());
        const size = Number(range?.[2] ?? this.size);
        if (!size) throw new FlipbookError('refused', 'The server hides Content-Range: see the CORS rules in docs/storage.md.');
        if (range && Number(range[1]) !== begin) throw new FlipbookError('network', 'The server sent another range.');
        if (data.length !== Math.min(end, size) - begin) throw new FlipbookError('network', 'The answer was cut short.');
        return { data, size };
      }
      if (response.ok) {
        const all = new Uint8Array(await response.arrayBuffer());
        return { data: begin === 0 && this.size === 0 ? all : all.slice(begin, end), size: all.length };
      }
      void response.body?.cancel();
      // S3 answers 403 when a link has run out, and some storage 400 or 401.
      if (renewed || typeof this.#pdf === 'string' || ![400, 401, 403].includes(response.status)) throw failure(response.status);
      if (this.#link === link) this.#link = null;
    }
  }

  /** One request for a new link serves all the ranges that wait for it. */
  #current(): Promise<Link> {
    if (this.#link && Date.now() < this.#renewAt) return this.#link;
    const pdf = this.#pdf;
    this.#renewAt = Infinity;
    const link = typeof pdf === 'string' ? Promise.resolve({ url: pdf }) : pdf().then((found) => {
      if (this.#link === link && found.expires_in) {
        const life = found.expires_in * 1000;
        this.#renewAt = Date.now() + Math.max(life - MARGIN, life * 0.8);
      }
      return found;
    });
    this.#link = link;
    link.catch(() => { if (this.#link === link) this.#link = null; });
    return link;
  }

  async #keepTrying<T>(work: () => Promise<T>, tries: number): Promise<T> {
    let pause = this.#options.pause ?? 500;
    let stalled = false;
    try {
      for (let count = 1; ; count++) {
        try {
          this.#closed.signal.throwIfAborted();
          return await work();
        } catch (error) {
          this.#closed.signal.throwIfAborted();
          // fetch() throws a TypeError when there is no connection.
          const passing = error instanceof FlipbookError ? error.code === 'network' : error instanceof TypeError;
          if (!passing) throw error;
          if (count >= tries) throw error instanceof FlipbookError ? error : new FlipbookError('network', 'The PDF could not be reached.');
          if (count === 2 && !stalled) {
            stalled = true;
            if (this.#stalled++ === 0) this.#options.onStall?.(true);
          }
        }
        await this.#wait(pause);
        pause = Math.min(pause * 2, LONGEST_PAUSE);
      }
    } finally {
      if (stalled && --this.#stalled === 0 && !this.#closed.signal.aborted) this.#options.onStall?.(false);
    }
  }

  /** Ends early when the connection comes back. */
  #wait(milliseconds: number): Promise<void> {
    const { signal } = this.#closed;
    return new Promise((resolve, reject) => {
      const end = (): void => {
        clearTimeout(timer);
        globalThis.removeEventListener?.('online', end);
        signal.removeEventListener('abort', end);
        if (signal.aborted) reject(signal.reason as Error); else resolve();
      };
      const timer = setTimeout(end, milliseconds);
      globalThis.addEventListener?.('online', end);
      signal.addEventListener('abort', end);
    });
  }
}
