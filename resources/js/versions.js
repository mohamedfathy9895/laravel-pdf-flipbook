// The page with the PDFs of a publication: see resources/views/versions.blade.php.
const same = new URL(import.meta.url).search;
const [{ send }, { explain }] = await Promise.all(['uploader', 'forms', 'dashboard'].map((name) => import(`./${name}.js${same}`)));
const { url, words } = JSON.parse(document.querySelector('main').dataset.flipbook);

for (const button of document.querySelectorAll('[data-do]')) {
  const { do: action, version, number } = button.dataset;
  button.addEventListener('click', async () => {
    if (!confirm(words[action].replace(':number', number))) return;
    button.disabled = true;
    try {
      await (action === 'online' ? send({ url }, 'POST', `versions/${version}/online`) : send({ url }, 'DELETE', `versions/${version}`));
      location.reload();
    } catch (error) {
      document.getElementById('status').textContent = explain(error, words);
      button.disabled = false;
    }
  });
}
