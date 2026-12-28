// The page with the settings of a publication: see resources/views/edit.blade.php.
const same = new URL(import.meta.url).search;
const [{ send }, { explain, mark: markFields }] = await Promise.all(['uploader', 'forms'].map((name) => import(`./${name}.js${same}`)));

const form = document.querySelector('form');
const { url, publication, words } = JSON.parse(form.dataset.flipbook);
const { title, slug, direction, state, date, password, open, fields } = form.elements;
const find = (id) => document.getElementById(id);
const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
/** The names of the server, and our fields. */
const FIELDS = { title, slug, published_at: date, password };
/** As it is on the server. */
let saved;

/** The time here, as the field wants it. */
function toField(time) {
  if (!time) return '';
  const at = new Date(time);
  return new Date(at.getTime() - at.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
}

function fill(now) {
  saved = now;
  title.value = now.title;
  slug.value = now.slug;
  const address = document.querySelector('.address');
  if (address) Object.assign(address, { href: now.url, textContent: decodeURI(now.url) });
  document.querySelector('h1').textContent = now.title;
  direction.value = now.direction;
  state.value = now.state;
  date.value = '';
  password.value = '';
  open.checked = false;
  find('protected').hidden = !now.has_password;
  find('password-about').textContent = now.has_password ? words.has_password : words.no_password;
  follow();
}

/** Shows the fields that belong to what is chosen. */
function follow() {
  const planned = state.value === 'scheduled';
  find('dated').hidden = !planned && state.value !== 'published';
  date.required = planned;
  find('date-about').textContent = (planned ? words.date_scheduled : words.date_published).replace(':zone', zone);
  // A date in the past plans nothing, and one in the future is not published.
  const fits = (value) => value && (new Date(value) > new Date()) === planned;
  date.value = [date.value, toField(saved.published_at)].find(fits) ?? '';
  password.disabled = open.checked;
}

/** Only what was changed, so that nothing else is touched. */
function changes() {
  const given = {};
  if (title.value.trim() !== saved.title) given.title = title.value.trim();
  if (slug.value.trim() !== saved.slug) given.slug = slug.value.trim();
  if (direction.value !== saved.direction) given.direction = direction.value;
  const dated = !find('dated').hidden && date.value !== '' && date.value !== toField(saved.published_at);
  if (state.value !== saved.state || dated) {
    given.state = state.value;
    // With the time zone, which may not be that of the server.
    if (dated || (state.value === 'scheduled' && date.value)) given.published_at = new Date(date.value).toISOString();
  }
  if (open.checked) given.password = null;
  else if (password.value.trim()) given.password = password.value;
  return given;
}

const mark = (errors) => markFields(FIELDS, errors, (name) => words.wrong[name === 'published_at' ? state.value : name]);

form.addEventListener('change', ({ target }) => { if (target.name === 'state' || target === open) follow(); });

form.addEventListener('submit', async (event) => {
  event.preventDefault();
  // A date that is only half filled in looks empty.
  if (!find('dated').hidden && date.validity.badInput) {
    find('status').textContent = words.errors.fields;
    mark({ published_at: [] });
    return;
  }
  const given = changes();
  const { activeElement } = document;
  fields.disabled = true;
  find('status').textContent = words.saving;
  mark({});
  let errors = {};
  try {
    fill(await send({ url }, 'PATCH', `publications/${saved.id}`, given));
    find('status').textContent = words.saved;
  } catch (error) {
    errors = error.fields ?? {};
    find('status').textContent = explain(error, words);
  } finally {
    fields.disabled = false;
  }
  // Fields that were turned off have lost it.
  activeElement?.focus();
  mark(errors);
});

find('delete').addEventListener('click', async ({ target }) => {
  if (!confirm(words.confirm.replace(':title', saved.title))) return;
  target.disabled = true;
  try {
    await send({ url }, 'DELETE', `publications/${saved.id}`);
    location.assign(url);
  } catch (error) {
    find('status').textContent = explain(error, words);
    target.disabled = false;
  }
});

fill(publication);
fields.disabled = false;
