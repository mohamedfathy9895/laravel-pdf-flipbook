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
