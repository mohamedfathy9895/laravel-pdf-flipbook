import type { LinkWords } from '../links.ts';

type Reason = 'network' | 'refused' | 'missing' | 'changed' | 'damaged' | 'protected' | 'other';

/** Everything the reader says, in one language. */
export interface Strings extends LinkWords {
  direction: 'ltr' | 'rtl';
  /** The name of a document that has no title. */
  document: string;
  controls: string;
  loading: string;
  stalled: string;
  retry: string;
  previous: string;
  next: string;
  page: string;
  /** Stands after the number of the page. */
  of: (count: number) => string;
  sidebar: string;
  pages: string;
  contents: string;
  pageNumber: (page: number) => string;
  zoomIn: string;
  zoomOut: string;
  fit: string;
  fullScreen: string;
  leaveFullScreen: string;
  more: string;
  view: string;
  book: string;
  single: string;
  scroll: string;
  download: string;
  print: string;
  printPages: string;
  printHint: (count: number) => string;
  printWrong: string;
  printFailed: string;
  printStart: string;
  printing: (done: number, count: number) => string;
  cancel: string;
  close: string;
  /** Read out when other pages are seen. */
  nowPages: (pages: number[], count: number) => string;
  nowZoom: (percent: number) => string;
  text: string;
  noText: string;
  errors: Record<Reason, string>;
}
