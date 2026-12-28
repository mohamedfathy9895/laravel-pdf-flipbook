// The page with links to send around: see resources/views/share.blade.php.
const { copy, qrPicture, saveQr } = await import(`./flipbook.js${new URL(import.meta.url).search}`);
const { words } = JSON.parse(document.querySelector('main').dataset.flipbook);
const say = (text) => { document.getElementById('status').textContent = text; };

/** Tells how it went, once it is known. */
const button = (made, work, done) => {
  made.hidden = false;
  made.addEventListener('click', async () => {
    say('');
    try {
      await work();
      say(done);
    } catch (error) {
      console.error(error);
      say(words.failed);
    }
  });
};

for (const made of document.querySelectorAll('[data-copy]')) button(made, () => copy(document.getElementById(made.dataset.copy)).then(() => made.focus()), words.copied);
for (const made of document.querySelectorAll('[data-qr]')) button(made, () => saveQr(made.dataset.qr, made.dataset.name), words.saved);
for (const place of document.querySelectorAll('[data-code]')) place.append(qrPicture(place.dataset.code));
// The email holds the text as it was changed.
for (const link of document.querySelectorAll('[data-mail]')) {
  document.getElementById(link.dataset.mail).addEventListener('input', ({ target }) => {
    link.href = `mailto:?subject=${encodeURIComponent(link.dataset.subject)}&body=${encodeURIComponent(target.value.replace(/\n/g, '\r\n'))}`;
  });
}
