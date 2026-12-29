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
  share: string;
  /** The name of the field that holds the link. */
  shareLink: string;
  /** A choice: the link opens this page instead of the beginning. */
  shareAt: (page: number) => string;
  /** A choice: a shorter link. */
  shareShort: string;
  shortFailed: string;
  /** Opens the list of programs of the device. */
  shareOthers: string;
  email: string;
  copy: string;
  copied: string;
  copyFailed: string;
  qrSave: string;
  search: string;
  /** The name of the field. */
  searchFor: string;
  searching: string;
  searchNone: string;
  /** Pages on which the words are, and how many of them are listed. */
  searchFound: (total: number, shown: number) => string;
  searchFailed: string;
  /** Lets the reader choose words on the page. */
  pick: string;
  pickHint: string;
  pickDone: string;
  copiedText: string;
  shareQuote: string;
  quoteLong: (most: number) => string;
  quoteFailed: string;
  /** Shows the text of an article without its layout. */
  readText: string;
  larger: string;
  smaller: string;
  resume: (page: number) => string;
  resumeGo: string;
  /** Beside a form: goes on without it. */
  skip: string;
  formMissing: string;
  formEmail: string;
  formSending: string;
  formFailed: string;
  /** Read out when other pages are seen. */
  nowPages: (pages: number[], count: number) => string;
  nowZoom: (percent: number) => string;
  text: string;
  noText: string;
  errors: Record<Reason, string>;
}
