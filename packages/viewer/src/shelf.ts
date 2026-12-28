import type { PDFDocumentProxy, RenderTask } from 'pdfjs-dist';
import type { Leaf } from './leaves.ts';
import { element } from './view.ts';

// Safari on phones refuses larger canvases.
const MAX_SIDE = 4096;
const MAX_AREA = 16e6;

/** Pixels per CSS pixel. More than two costs memory and is hardly seen. */
export const density = (): number => Math.min(globalThis.devicePixelRatio || 1, 2);

/** The largest width, in pixels, at which a leaf may be drawn. */
export function allowedWidth(leaf: Leaf, wanted: number): number {
  const ratio = leaf.height / leaf.width;
  return Math.max(1, Math.round(Math.min(wanted, MAX_SIDE, MAX_SIDE / ratio, Math.sqrt(MAX_AREA / ratio))));
}

/** Gives what lies over a leaf. */
export interface Overlay {
  on(leaf: Leaf): Promise<HTMLElement[]>;
  /** Coloured places, which may change: see refresh(). */
  marks(leaf: Leaf): HTMLElement[];
}

interface Drawing { width: number; canvas: HTMLCanvasElement; links: HTMLElement | null; marks: HTMLElement | null }

/**
 * Draws the leaves that are looked at, one at a time, into their holders, and
 * empties the others, so that a long book does not fill the memory.
 */
export class Shelf {
  readonly #document: PDFDocumentProxy;
  readonly #leaves: Leaf[];
  readonly #holders: HTMLElement[];
  readonly #onError: (error: Error) => void;
  readonly #links: Overlay | null;
  readonly #drawn = new Map<number, Drawing>();
  readonly #broken = new Set<number>();
  #wanted = new Map<number, number>();
  #current: { index: number; width: number; task: RenderTask | null } | null = null;
  #closed = false;

  constructor(document: PDFDocumentProxy, leaves: Leaf[], holders: HTMLElement[], onError: (error: Error) => void, links: Overlay | null = null) {
    this.#document = document;
    this.#leaves = leaves;
    this.#holders = holders;
    this.#onError = onError;
    this.#links = links;
  }

  /**
   * @param indexes the leaves to have ready, the most urgent first
   * @param width of a leaf on the screen, in CSS pixels
   */
  show(indexes: number[], width: (index: number) => number): void {
    this.#wanted = new Map(indexes.filter((i) => i >= 0 && i < this.#leaves.length)
      .map((i) => [i, allowedWidth(this.#leaves[i]!, width(i) * density())]));
    for (const [index, { canvas, links, marks }] of this.#drawn) {
      if (this.#wanted.has(index)) continue;
      this.#drawn.delete(index);
      canvas.remove();
      links?.remove();
      marks?.remove();
      // Safari frees the memory of a canvas late, unless it is made small.
      canvas.width = canvas.height = 0;
      const page = this.#leaves[index]!.page;
      if (![...this.#wanted.keys()].some((i) => this.#leaves[i]!.page === page)) {
        void this.#document.getPage(page).then((found) => found.cleanup()).catch(() => undefined);
      }
    }
    const { index, width: now, task } = this.#current ?? { index: -1, width: 0, task: null };
    if (index >= 0 && !this.#near(now, this.#wanted.get(index))) task?.cancel();
    void this.#work();
  }

  canvas(index: number): HTMLCanvasElement | undefined {
    return this.#drawn.get(index)?.canvas;
  }

  get isClosed(): boolean {
    return this.#closed;
  }

  /** Colours the marked places again. */
  refresh(): void {
    for (const [index, drawing] of this.#drawn) {
      drawing.marks?.remove();
      const marks = this.#links?.marks(this.#leaves[index]!) ?? [];
      drawing.marks = marks.length ? element('fbk-marks', ...marks) : null;
      if (drawing.marks) drawing.canvas.after(drawing.marks);
    }
  }

  close(): void {
    this.#closed = true;
    this.#current?.task?.cancel();
    this.show([], () => 0);
  }

  /** Slightly blurred is fine, much larger than needed is a waste. */
  #near(width: number, wanted: number | undefined): boolean {
    return wanted !== undefined && width >= wanted * 0.9 && width <= wanted * 1.6;
  }

  async #work(): Promise<void> {
    if (this.#current) return;
    for (;;) {
      if (this.#closed) return;
      const next = [...this.#wanted].find(([i, width]) => !this.#broken.has(i) && !this.#near(this.#drawn.get(i)?.width ?? 0, width));
      if (!next) return;
      const [index, width] = next;
      this.#current = { index, width, task: null };
      try {
        const canvas = await this.#draw(this.#leaves[index]!, width);
        if (canvas && this.#wanted.has(index)) {
          const before = this.#drawn.get(index);
          before?.canvas.remove();
          this.#drawn.set(index, { width, canvas, links: before?.links ?? null, marks: before?.marks ?? null });
          // Below the links, which stay when a page is drawn again.
          this.#holders[index]!.prepend(canvas);
          if (!before) {
            this.refresh();
            void this.#link(index);
          }
        }
      } catch (error) {
        if (!this.#closed && (error as Error).name !== 'RenderingCancelledException') {
          this.#broken.add(index);
          this.#holders[index]!.classList.add('fbk-broken');
          this.#onError(error as Error);
        }
      } finally {
        this.#current = null;
      }
    }
  }

  async #link(index: number): Promise<void> {
    // A page is of use without its links, so a failure is not reported.
    const links = await this.#links?.on(this.#leaves[index]!).catch(() => []);
    const drawing = this.#drawn.get(index);
    if (!links?.length || !drawing || drawing.links) return;
    drawing.links = element('fbk-links', ...links);
    this.#holders[index]!.append(drawing.links);
  }

  async #draw(leaf: Leaf, width: number): Promise<HTMLCanvasElement | null> {
    const page = await this.#document.getPage(leaf.page);
    if (this.#closed || !this.#current) return null;
    // Its real size, should the one that was given be wrong.
    const real = page.getViewport({ scale: 1 }).width / (leaf.half ? 2 : 1);
    const viewport = page.getViewport({ scale: width / real });
    const canvas = globalThis.document.createElement('canvas');
    canvas.width = width;
    canvas.height = Math.max(1, Math.round(viewport.height));
    const task = page.render({
      canvas, viewport,
      ...(leaf.half === 'right' ? { transform: [1, 0, 0, 1, -width, 0] } : {}),
    });
    this.#current.task = task;
    await task.promise;
    return canvas;
  }
}
