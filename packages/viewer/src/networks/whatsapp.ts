import type { Network } from './index.ts';

export const whatsapp: Network = {
  name: 'WhatsApp',
  address: (url, text) => `https://wa.me/?text=${encodeURIComponent(`${text}\n${url}`)}`,
};
