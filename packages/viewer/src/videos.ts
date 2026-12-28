import { button, make } from './dom.ts';
import { icon } from './icons.ts';
import type { Leaf } from './leaves.ts';
import { placeOn, type LinkWords } from './links.ts';

/** A video on a page. Name one of "youtube", "vimeo" and "src". */
export interface Video {
  /** From 1. */
  page: number;
  /** Its place, as shares of the page from its top left corner, also in books read from right to left. */
  x: number;
  y: number;
  width: number;
  height: number;
  title: string;
  /** The code of the video there. */
  youtube?: string;
  /** The number of the video there. For videos that are not listed, "number/code" as in their address. */
  vimeo?: string;
  /** The address of a video file. */
  src?: string;
}

/** Nothing is loaded from here before somebody presses the button. */
function player({ youtube, vimeo, src, title }: Video): HTMLElement | null {
  let address: string;
  if (youtube && /^[\w-]{6,20}$/.test(youtube)) {
    address = `https://www.youtube-nocookie.com/embed/${youtube}?autoplay=1&rel=0`;
  } else if (vimeo && /^\d+(\/\w+)?$/.test(vimeo)) {
    const [number, code] = vimeo.split('/');
    address = `https://player.vimeo.com/video/${number}?autoplay=1&dnt=1${code ? `&h=${code}` : ''}`;
  } else {
    if (!src || !['http:', 'https:'].includes(new URL(src, location.href).protocol)) return null;
    return make('video', { src, title, controls: true, autoplay: true, playsinline: true });
  }
  return make('iframe', {
    src: address, title, allow: 'autoplay; fullscreen; encrypted-media; picture-in-picture', allowfullscreen: true,
    // YouTube plays only when it is told which site asks.
    referrerpolicy: 'strict-origin-when-cross-origin',
  });
}

/** Puts buttons on the pages, and plays the videos over the book. */
export class Videos {
  readonly #list: Video[];
  readonly #root: HTMLElement;
  readonly #words: LinkWords;
  #playing: HTMLDialogElement | null = null;

  constructor(list: Video[], root: HTMLElement, words: LinkWords) {
    this.#list = list;
    this.#root = root;
    this.#words = words;
  }

  /** The buttons on a leaf. */
  on(leaf: Leaf): HTMLElement[] {
    return this.#list.flatMap((video) => {
      const { page, x, y, width, height, title } = video;
      const place = page === leaf.page ? placeOn(leaf.half, [x, y, x + width, y + height], 1, 1) : null;
      if (!place) return [];
      const label = this.#words.playVideo(title);
      const made = make('button', { type: 'button', class: 'fbk-link fbk-video', 'aria-label': label, title: label }, icon('play'));
      for (const [name, share] of Object.entries(place)) made.style.setProperty(name, `${share * 100}%`);
      made.addEventListener('click', () => this.#play(video));
      return [made];
    });
  }

  destroy(): void {
    this.#playing?.remove();
  }

  #play(video: Video): void {
    const shown = player(video);
    if (!shown || this.#playing) return;
    const dialog = make('dialog', { class: 'fbk-player', 'aria-label': video.title }, button(this.#words.close, () => dialog.close(), 'close'), shown);
    this.#playing = dialog;
    // Whatever is done here must not turn the pages below.
    for (const type of ['keydown', 'pointerdown', 'click', 'dblclick', 'wheel', 'touchstart', 'touchmove']) {
      dialog.addEventListener(type, (event) => event.stopPropagation());
    }
    dialog.addEventListener('close', () => {
      dialog.remove();
      this.#playing = null;
    });
    this.#root.append(dialog);
    dialog.showModal();
  }
}
