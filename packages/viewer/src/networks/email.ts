import type { Network } from './index.ts';

export const email: Network = {
  name: (strings) => strings.email,
  address: (url, text) => `mailto:?subject=${encodeURIComponent(text)}&body=${encodeURIComponent(`${text}\n${url}`)}`,
};
