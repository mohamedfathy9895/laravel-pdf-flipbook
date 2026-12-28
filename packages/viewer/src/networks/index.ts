import type { Strings } from '../locales/strings.ts';
import { email } from './email.ts';
import { facebook } from './facebook.ts';
import { linkedin } from './linkedin.ts';
import { telegram } from './telegram.ts';
import { whatsapp } from './whatsapp.ts';
import { x } from './x.ts';

/** A place where readers can share a link. Nothing is loaded from it: it is only a link. */
export interface Network {
  /** As it calls itself, or one of our texts. */
  name: string | ((strings: Strings) => string);
  address: (url: string, text: string) => string;
}

/** To add one, copy a file of this folder and list it here, where readers will see it. */
export const networks: Record<string, Network> = { whatsapp, facebook, x, linkedin, telegram, email };
