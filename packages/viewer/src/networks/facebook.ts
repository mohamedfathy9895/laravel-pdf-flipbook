import type { Network } from './index.ts';

export const facebook: Network = {
  name: 'Facebook',
  // It takes no text, but reads the title and picture from the page.
  address: (url) => `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`,
};
