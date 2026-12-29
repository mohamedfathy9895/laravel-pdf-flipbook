/** What the forms of the dashboard share. */

/**
 * Shows what is wrong beside each field and goes to the first one. Every field
 * has an element for that, whose id is its own with "-error".
 *
 * @param {Record<string, HTMLInputElement>} fields by the names that the server uses
 * @param {Record<string, unknown>} errors by the same names
 * @param {(name: string) => string} text
 */
export function mark(fields, errors, text) {
  for (const [name, field] of Object.entries(fields)) {
    const place = document.getElementById(`${field.id}-error`);
    const wrong = name in errors;
    place.hidden = !wrong;
    place.textContent = wrong ? text(name) : '';
    if (wrong) field.setAttribute('aria-invalid', 'true'); else field.removeAttribute('aria-invalid');
  }
  Object.entries(fields).find(([name]) => name in errors)?.[1].focus();
}

/** Why something was not saved. */
export function explain(error, words) {
  console.error(error);
  return words.errors[error.code] ?? (Object.keys(error.fields ?? {}).length ? words.errors.fields : words.errors.other);
}

/** A button that does something, or a link that leads somewhere. */
export function make(tag, text, more = {}, work = null) {
  const made = Object.assign(document.createElement(tag), { textContent: text, ...(tag === 'button' && { type: 'button' }), ...more });
  if (work) made.addEventListener('click', work);
  return made;
}

/** Asks before a form with "data-confirm" is sent. */
export function confirmForms() {
  for (const form of document.querySelectorAll('form[data-confirm]')) {
    form.addEventListener('submit', (event) => { if (!confirm(form.dataset.confirm)) event.preventDefault(); });
  }
}
