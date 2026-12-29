// The types of PDF.js, for all other files. The package comes with PDF.js built, so those who
// install it may not have pdfjs-dist: then these types are "any", and nothing else breaks.
/** @ts-ignore This line has to reach the built types, which only comments of this kind do. */
export type { PDFDocumentProxy, RenderTask } from 'pdfjs-dist';
