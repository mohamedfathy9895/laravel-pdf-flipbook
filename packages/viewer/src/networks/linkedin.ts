import type { Network } from './index.ts';

export const linkedin: Network = {
  name: 'LinkedIn',
  // It takes no text, but reads the title and picture from the page.
  address: (url) => `https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(url)}`,
};
