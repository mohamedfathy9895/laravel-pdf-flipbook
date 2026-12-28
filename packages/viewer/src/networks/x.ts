import type { Network } from './index.ts';

export const x: Network = {
  name: 'X',
  address: (url, text) => `https://x.com/intent/post?text=${encodeURIComponent(text)}&url=${encodeURIComponent(url)}`,
};
