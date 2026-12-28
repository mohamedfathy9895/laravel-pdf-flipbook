// The page with the upload form: see resources/views/publish.blade.php.
const same = new URL(import.meta.url).search;
const [{ send, upload }, { complete }] = await Promise.all(['uploader', 'complete'].map((name) => import(`./${name}.js${same}`)));

const form = document.querySelector('form');
const { url, publication, words } = JSON.parse(form.dataset.flipbook);
const [state, bar, actions] = ['status', 'progress', 'actions'].map((name) => document.getElementById(name));
/** Seconds without any change after which cron has probably stopped. */
const PATIENCE = 180;
const wait = (seconds) => new Promise((resolve) => { setTimeout(resolve, seconds * 1000); });

/** @param {number|null} share from 0 to 1, or null to hide the bar */
function show(text, share = null, ...buttons) {
  if (state.textContent !== text) state.textContent = text;
  bar.hidden = share === null;
  bar.value = share ?? 0;
  actions.replaceChildren(...buttons);
}

function button(label, work) {
  const made = Object.assign(document.createElement('button'), { type: 'button', textContent: label });
  made.addEventListener('click', () => { made.disabled = true; work(); });
  return made;
}

function link(label, href) {
  return Object.assign(document.createElement('a'), { href, textContent: label });
}

/** Closing the page now would stop the work. */
const leaving = (event) => event.preventDefault();
const busy = (yes) => window[yes ? 'addEventListener' : 'removeEventListener']('beforeunload', leaving);

function reason(error) {
  console.error(error);
  return words.errors[error.code] ?? (error.name === 'UploadError' && error.message !== error.code ? error.message : words.errors.other);
}

form.addEventListener('submit', async (event) => {
  event.preventDefault();
  const { file, title, direction, state: after, fields } = form.elements;
  const [chosen] = file.files;
  if (!chosen) return;
  fields.disabled = true;
  busy(true);
  show(words.uploading, 0);
  let version;
  try {
    version = await upload(chosen, {
      url, onProgress: (share) => show(words.uploading, share),
      ...(publication ? { publication } : { title: title.value.trim() || undefined, direction: direction.value, state: after.value }),
    });
  } catch (error) {
    show(reason(error));
    fields.disabled = false;
    return;
  } finally {
    busy(false);
  }
  // A reload goes on with this one.
  history.replaceState(null, '', `?version=${version.id}${publication ? `&publication=${publication}` : ''}`);
  await follow(version.id);
});

/** Shows how the processing goes, until there is something to read. */
async function follow(id) {
  form.elements.fields.hidden = true;
  try {
    const again = async (action) => {
      // Refused when it is going on already, which is just as well.
      await send({ url }, 'POST', `versions/${id}/${action}`).catch((error) => { if (error.status !== 409) throw error; });
    };
    let last = '';
    let since = Date.now();
    for (;;) {
      const version = await send({ url }, 'GET', `versions/${id}/status`);
      if (version.status === 'failed') {
        const go = (action) => () => again(action).catch((error) => show(reason(error))).then(() => follow(id));
        return show(version.error, null, button(words.retry, go('retry')), ...(version.can_skip ? [button(words.skip, go('skip'))] : []), another());
      }
      if (version.status === 'ready') return await finish(version);
      const now = `${version.status} ${version.step} ${version.progress}`;
      if (now !== last) [last, since] = [now, Date.now()];
      const late = Date.now() - since > PATIENCE * 1000;
      show(late ? words.late : version.status === 'pending' && !version.progress ? words.waiting : words.processing, version.progress / 100);
      await wait(2);
    }
  } catch (error) {
    show(reason(error), null, button(words.retry, () => follow(id)), another());
  }
}

async function finish(version) {
  const { id, url: address, state: now } = version.publication;
  const links = [link(words.read, address), link(words.settings, `${url}/publications/${id}/edit`)];
  if (version.wanted.length) {
    busy(true);
    show(words.completing, 0);
    try {
      await complete(version.id, { url, onProgress: (share) => show(words.completing, share) });
    } catch (error) {
      console.error(error);
      // The server may have refused the PDF, now that its pages are counted.
      const { status } = await send({ url }, 'GET', `versions/${version.id}/status`);
      if (status === 'failed') return await follow(version.id);
      return show(words.incomplete, null, ...links, button(words.retry, () => follow(version.id)), another());
    } finally {
      busy(false);
    }
  }
  show(words.done[now], null, ...links, another());
}

const another = () => link(words.another, location.pathname);

const started = Number(new URLSearchParams(location.search).get('version'));
if (started) follow(started); else form.elements.fields.disabled = false;
