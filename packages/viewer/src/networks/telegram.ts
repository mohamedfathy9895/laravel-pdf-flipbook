import type { Network } from './index.ts';

export const telegram: Network = {
  name: 'Telegram',
  address: (url, text) => `https://t.me/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(text)}`,
};
