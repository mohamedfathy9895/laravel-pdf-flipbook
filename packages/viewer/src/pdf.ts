import type { PDFDocumentProxy } from 'pdfjs-dist';
import type { Size } from './leaves.ts';
import { FlipbookError, Source, type Pdf, type SourceOptions } from './source.ts';

type PdfJs = typeof import('pdfjs-dist');

/** Put in by build.mjs. Keeps browsers from mixing files of two versions that they have stored. */
declare const PDFJS_VERSION: string;

/** The first request is larger, as most files begin or end with their index. */
const START = 128 * 1024;
// Small, because PDF.js asks for neighbouring ranges together anyway.
const RANGE = 32 * 1024;
/** Read by the browser as it is, not looked up when the viewer is built. */
const load = (address: string): Promise<PdfJs> => import(/* webpackIgnore: true */ /* @vite-ignore */ address) as Promise<PdfJs>;

export interface OpenedPdf {
  document: PDFDocumentProxy;
  sizes(): Promise<Size[]>;
  close(): Promise<void>;
}

export interface OpenOptions extends SourceOptions {
  /** Address of the folder "pdfjs". By default it is beside this file. */
  pdfjs?: string | undefined;
  /** A part of the file cannot be had any more. PDF.js would wait for it for ever. */
  onError?: (error: Error) => void;
}

/** Opens a PDF of which only the parts that are read get downloaded. */
export async function openPdf(pdf: Pdf, { pdfjs: place, onError = () => undefined, ...options }: OpenOptions = {}): Promise<OpenedPdf> {
  const folder = new URL((place ?? new URL('./pdfjs/', import.meta.url).href).replace(/\/?$/, '/'), document.baseURI).href;
  const source = new Source(pdf, options);
  const done = new AbortController();
  try {
    const [pdfjs, first] = await Promise.all([load(`${folder}pdf.min.js?v=${PDFJS_VERSION}`), source.start(START)]);
    pdfjs.GlobalWorkerOptions.workerSrc ||= `${folder}pdf.worker.min.js?v=${PDFJS_VERSION}`;
    const settings = {
      cMapUrl: `${folder}cmaps/`, cMapPacked: true, iccUrl: `${folder}iccs/`,
      standardFontDataUrl: `${folder}standard_fonts/`, wasmUrl: `${folder}wasm/`,
    };
    const failed = new Set([onError]);
    /** Fails with the reading of the file, for which PDF.js would wait for ever. */
    const until = async <T>(work: Promise<T>): Promise<T> => {
      let fail = onError;
      const failure = new Promise<never>((_, reject) => { fail = reject; });
      failed.add(fail);
      options.signal?.addEventListener('abort', () => fail(options.signal!.reason as Error), { signal: done.signal });
      try { return await Promise.race([work, failure]); } finally { failed.delete(fail); }
    };
    let task;
    if (first.length >= source.size) {
      task = pdfjs.getDocument({ ...settings, data: first });
    } else {
      const range = new pdfjs.PDFDataRangeTransport(source.size, first);
      range.requestDataRange = (begin: number, end: number): void => {
        source.read(begin, end).then(
          (data) => range.onDataRange(begin, data),
          (error: Error) => { if (error.name !== 'AbortError') for (const fail of failed) fail(error); },
        );
      };
      task = pdfjs.getDocument({ ...settings, range, rangeChunkSize: RANGE, disableAutoFetch: true, disableStream: true });
    }
    const close = (): Promise<void> => { done.abort(); source.close(); return task.destroy(); };
    try {
      const opened = await until(task.promise);
      const sizes = async (): Promise<Size[]> => {
        const known = source.pages;
        if (known?.length === opened.numPages && known.every(([width, height]) => width > 0 && height > 0)) {
          return known.map(([width, height]) => ({ width, height }));
        }
        return await until(Promise.all(Array.from({ length: opened.numPages }, async (_, i) => {
          const { width, height } = (await opened.getPage(i + 1)).getViewport({ scale: 1 });
          return { width, height };
        })));
      };
      return { document: opened, sizes, close };
    } catch (error) {
      void close();
      throw error;
    }
  } catch (error) {
    source.close();
    const name = (error as Error).name;
    if (name === 'PasswordException') throw new FlipbookError('protected', 'The PDF asks for a password.');
    if (name === 'InvalidPDFException' || name === 'FormatError') throw new FlipbookError('damaged', 'The PDF is damaged.');
    throw error;
  }
}
