/** The same as copy(), for text that is in no field. */
export async function copyText(text: string): Promise<void> {
  const field = document.createElement('textarea');
  field.value = text;
  field.className = 'fbk-unseen';
  const before = document.activeElement as HTMLElement | null;
  // Inside a dialog that is open, nothing outside of it can be selected.
  (before?.closest('dialog, .fbk-reader') ?? document.body).append(field);
  try {
    await copy(field);
  } finally {
    field.remove();
    before?.focus({ preventScroll: true });
  }
}

/**
 * Puts the text of a field into the clipboard. Browsers offer the modern way
 * only on encrypted sites. Fails when neither way is allowed; the text is then
 * selected, so that the keyboard can copy it.
 */
export async function copy(field: HTMLInputElement | HTMLTextAreaElement): Promise<void> {
  field.focus();
  field.select();
  try {
    await navigator.clipboard.writeText(field.value);
  } catch {
    if (!document.execCommand('copy')) throw new Error('The browser does not allow copying.');
  }
}
