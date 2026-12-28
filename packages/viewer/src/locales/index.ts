import { ar } from './ar.ts';
import { en } from './en.ts';
import type { Strings } from './strings.ts';

/** To add a language, copy en.ts and list it here. */
export const locales: Record<string, Strings> = { ar, en };

/** The best match for a language such as "ar-EG", or English. */
export function localeFor(language: string): { name: string; strings: Strings } {
  const short = language.toLowerCase().split(/[-_]/)[0]!;
  const name = [language, short].find((key) => Object.hasOwn(locales, key)) ?? 'en';
  return { name, strings: locales[name]! };
}
