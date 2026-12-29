import { button, Drop, make } from './dom.ts';
import type { Strings } from './locales/strings.ts';
import { boxes, pattern, plain, type Line } from './text.ts';
import type { Viewer } from './viewer.ts';

export interface SearchAnswer {
  /** How many pages were found; the list may be shorter. */
  total: number;
  results: {
    page: number;
    /** Pieces of the text, and whether each was looked for. */
    snippet: [string, boolean][];
    /** Left, top, width and height of the words, as shares of the page. */
    marks: [number, number, number, number][];
  }[];
}
export type Search = (query: string, signal: AbortSignal) => Promise<SearchAnswer>;

const MOST = 100;
const PAUSE = 300;
/** After so long, what was typed is what the reader meant. */
const SETTLED = 2000;

/** Looks through the text that the PDF holds. A server that knows the text is faster, and reads Arabic better. */
export function searchIn(viewer: Viewer): Search {
  const known = new Map<number, Line[]>();
  return async (query, signal) => {
    const words = plain(query).split(' ').filter(Boolean).slice(0, 12);
    const together: SearchAnswer['results'] = [];
    const apart: SearchAnswer['results'] = [];
    if (!words.length) return { total: 0, results: [] };
    const whole = pattern(words);
    const each = words.map((word) => pattern([word]));
    for (let page = 1; page <= viewer.pageCount; page++) {
      signal.throwIfAborted();
      const lines = known.get(page) ?? await viewer.lines(page).catch(() => []);
      known.set(page, lines);
      const all = lines.flat();
      let text = '';
      const starts: [number, number][] = [];
      all.forEach(([word], number) => {
        for (const part of plain(word).split(' ').filter(Boolean)) {
          if (text) text += ' ';
          starts.push([text.length, number]);
          text += part;
        }
      });
      const found = (one: RegExp): number[] => [...text.matchAll(one)].flatMap(({ index, 0: match }) => (
        starts.filter(([start]) => start >= index && start < index + match.length).map(([, number]) => number)));
      let numbers = found(whole);
      const list = numbers.length ? together : apart;
      if (!numbers.length) {
        const parts = each.map(found);
        numbers = parts.every((part) => part.length) ? parts.flat() : [];
      }
      if (!numbers.length) continue;
      const marked = new Set(numbers);
      const first = Math.min(...numbers);
      const [from, to] = [Math.max(0, first - 8), Math.min(all.length, first + 17)];
      const snippet: [string, boolean][] = from > 0 ? [['… ', false]] : [];
      for (let i = from; i < to; i++) snippet.push([`${i > from ? ' ' : ''}${all[i]![0]}`, marked.has(i)]);
      if (to < all.length) snippet.push([' …', false]);
      list.push({ page, snippet, marks: boxes(lines, marked) });
    }
    const results = [...together, ...apart];
    return { total: results.length, results: results.slice(0, MOST) };
  };
}

/** Beside the book: a field, and the pages on which the words are. */
export class SearchPanel {
  readonly element: HTMLElement;
  readonly drop: Drop;
  readonly #viewer: Viewer;
  readonly #strings: Strings;
  readonly #search: Search;
  readonly #onChoice: () => void;
  readonly #onSearch: (query: string) => void;
  readonly #field: HTMLInputElement;
  readonly #status = make('p', { role: 'status' });
  readonly #list = make('ol');
  #running: AbortController | null = null;
  #timer: ReturnType<typeof setTimeout> | undefined;
  #asked = '';
  #told = '';
  #teller: ReturnType<typeof setTimeout> | undefined;
  #answer: SearchAnswer | null = null;

  /**
   * @param onSearch told the words, once the reader has finished typing them
   * @param onChoice a result was chosen
   */
  constructor(viewer: Viewer, opener: HTMLButtonElement, strings: Strings, search: Search, onSearch: (query: string) => void, onChoice: () => void) {
    this.#onSearch = onSearch;
    this.#viewer = viewer;
    this.#strings = strings;
    this.#search = search;
    this.#onChoice = onChoice;
    this.#field = make('input', { type: 'search', 'aria-label': strings.searchFor, placeholder: strings.searchFor, dir: 'auto', autocomplete: 'off', enterkeyhint: 'search', maxlength: '200' });
    const form = make('form', { role: 'search' }, this.#field);
    form.addEventListener('submit', (event) => { event.preventDefault(); void this.#run(); });
    this.#field.addEventListener('input', () => {
      clearTimeout(this.#timer);
      this.#timer = setTimeout(() => void this.#run(), PAUSE);
    });
    this.element = make('section', { class: 'fbk-sidebar fbk-search', 'aria-label': strings.search },
      make('div', { class: 'fbk-head' }, make('strong', {}, strings.search), button(strings.close, () => this.drop.set(false), 'close')), form, this.#status, this.#list);
    this.drop = new Drop(opener, this.element, (open) => {
      if (open) this.#field.select();
      this.#colour(open);
    });
  }

  destroy(): void {
    clearTimeout(this.#timer);
    clearTimeout(this.#teller);
    this.#running?.abort();
  }

  /** @param colour whether the words that were found are coloured on the pages */
  #colour(colour: boolean): void {
    this.#viewer.highlight(!colour ? [] : (this.#answer?.results ?? []).flatMap(({ page, marks }) => (
      marks.map(([x, y, width, height]) => ({ page, x, y, width, height })))));
  }

  #tell(): void {
    clearTimeout(this.#teller);
    if (this.#answer && this.#asked && this.#asked !== this.#told) this.#onSearch(this.#told = this.#asked);
  }

  async #run(): Promise<void> {
    clearTimeout(this.#timer);
    clearTimeout(this.#teller);
    const query = this.#field.value.trim();
    if (query === this.#asked && this.#answer) return;
    this.#running?.abort();
    this.#asked = query;
    const running = new AbortController();
    this.#running = running;
    const { searching, searchFound, searchNone, searchFailed } = this.#strings;
    this.#status.textContent = query ? searching : '';
    try {
      const answer = query ? await this.#search(query, running.signal) : { total: 0, results: [] };
      if (running.signal.aborted) return;
      this.#answer = answer;
      this.#teller = setTimeout(() => this.#tell(), SETTLED);
      const { total, results } = answer;
      this.#status.textContent = !query ? '' : total ? searchFound(total, results.length) : searchNone;
      this.#show();
    } catch {
      if (running.signal.aborted) return;
      this.#answer = null;
      this.#show();
      this.#status.textContent = searchFailed;
    }
    this.#colour(this.drop.isOpen);
  }

  #show(): void {
    this.#list.scrollTop = 0;
    this.#list.replaceChildren(...(this.#answer?.results ?? []).map(({ page, snippet, marks }) => {
      const made = make('button', { type: 'button' }, make('strong', {}, this.#strings.pageNumber(page)),
        make('span', { dir: 'auto' }, ...snippet.map(([text, found]) => (found ? make('mark', {}, text) : text))));
      made.addEventListener('click', () => {
        this.#tell();
        const [first] = marks;
        if (first) this.#viewer.reveal({ page, x: first[0], y: first[1], width: first[2], height: first[3] }); else this.#viewer.goTo(page);
        this.#onChoice();
        // The words stay coloured when the panel closes over the book.
        this.#colour(true);
      });
      return make('li', {}, made);
    }));
  }
}
