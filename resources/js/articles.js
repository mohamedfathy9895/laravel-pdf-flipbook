// The page with the articles of a publication: see resources/views/articles.blade.php.
const same = new URL(import.meta.url).search;
const [{ send }, { drawPage, shrink }, { explain, make, mark }] = await Promise.all(
  ['uploader', 'complete', 'forms'].map((name) => import(`./${name}.js${same}`)),
);

const form = document.querySelector('form');
const { url, publication, version, pages, articles, words } = JSON.parse(form.dataset.flipbook);
const { title, slug, section, author, first_page, last_page, excerpt, picture, file, fields } = form.elements;
const FIELDS = { title, slug, section, author, first_page, last_page, excerpt, image: file };
const find = (id) => document.getElementById(id);
const status = find('status');
/** The one being changed, or null for a new one. */
let current = null;

function list() {
  articles.sort((a, b) => a.first_page - b.first_page || a.id - b.id);
  find('none').hidden = articles.length > 0;
  find('articles').replaceChildren(...articles.map((article) => {
    const heading = make('h3', article.title, { dir: 'auto' });
    const { first_page: from, last_page: to } = article;
    const about = make('p', '', { className: 'about' });
    about.append(
      make('span', (from === to ? words.page : words.pages).replace(':from', from).replace(':to', to)),
      ...(article.section ? [make('span', article.section, { dir: 'auto' })] : []),
      make('a', words.open, { href: article.url, ariaLabel: `${words.open}: ${article.title}` }),
      make('button', words.edit, { className: 'plain', ariaLabel: `${words.edit}: ${article.title}` }, () => { edit(article); title.focus(); }),
      make('button', words.remove, { className: 'plain', ariaLabel: `${words.remove}: ${article.title}` }, () => remove(article)),
    );
    const item = document.createElement('li');
    item.append(heading, about);
    if (article.moved) item.append(moved(article));
    return item;
  }));
  find('sections').replaceChildren(...[...new Set(articles.map(({ section: name }) => name).filter(Boolean))].map((value) => make('option', '', { value })));
}

/** After the PDF was replaced: is the article still where it was? */
function moved(article) {
  const { first_page: from, last_page: to, suggested_page: page } = article;
  const settle = (given) => async () => {
    try {
      Object.assign(article, { moved: false }, await send({ url }, 'PATCH', `articles/${article.id}`, given));
      if (current === article) edit(null);
      list();
      status.textContent = words.saved;
    } catch (error) {
      status.textContent = explain(error, words);
    }
  };
  const note = make('p', `${page ? words.moved.replace(':page', page) : words.moved_unknown} `, { className: 'work buttons' });
  if (page && page !== from) {
    note.append(make('button', words.move.replace(':page', page), { className: 'plain', ariaLabel: `${words.move.replace(':page', page)}: ${article.title}` },
      settle({ first_page: page, last_page: Math.min(pages ?? Infinity, page + to - from) })));
  }
  note.append(make('button', words.stay.replace(':page', from), { className: 'plain', ariaLabel: `${words.stay.replace(':page', from)}: ${article.title}` }, settle({ confirmed: true })));
  return note;
}

function edit(article) {
  current = article;
  form.reset();
  for (const name of ['title', 'slug', 'section', 'author', 'first_page', 'last_page', 'excerpt']) form.elements[name].value = article?.[name] ?? '';
  find('editing').textContent = article ? words.change : words.new;
  find('keep').hidden = !article?.image;
  find('stop').hidden = !article;
  // A new one gets its address from its title.
  find('addressed').hidden = !article;
  picture.value = article ? (article.image ? 'keep' : 'none') : 'page';
  status.textContent = '';
  mark(FIELDS, {}, () => '');
  follow();
}

function follow() {
  find('chosen').hidden = picture.value !== 'file';
}

async function remove(article) {
  if (!confirm(words.confirm.replace(':title', article.title))) return;
  try {
    await send({ url }, 'DELETE', `articles/${article.id}`);
    articles.splice(articles.indexOf(article), 1);
    if (current === article) edit(null);
    list();
    status.textContent = words.removed;
    title.focus();
  } catch (error) {
    status.textContent = explain(error, words);
  }
}

/** The new picture as a JPEG, null for none, or undefined to leave it as it is. */
async function newPicture(page) {
  if (picture.value === 'file') return shrink(file.files[0]);
  if (picture.value === 'page') return drawPage(version, page, { url });
  return picture.value === 'none' && current?.image ? null : undefined;
}

form.addEventListener('change', ({ target }) => { if (target.name === 'picture') follow(); });
find('stop').addEventListener('click', () => { edit(null); title.focus(); });

form.addEventListener('submit', async (event) => {
  event.preventDefault();
  const missing = picture.value === 'file' && !file.files.length ? { image: [] } : {};
  const { activeElement } = document;
  const wrong = (errors) => mark(FIELDS, errors, (name) => words.wrong[name].replace(':pages', pages ?? ''));
  wrong(missing);
  if ('image' in missing) {
    status.textContent = words.errors.fields;
    return;
  }
  fields.disabled = true;
  status.textContent = words.saving;
  let errors = {};
  let message = words.saved;
  try {
    const given = Object.fromEntries(['title', 'section', 'author', 'excerpt', 'first_page', 'last_page'].map((name) => [name, form.elements[name].value.trim() || null]));
    if (current && slug.value.trim() !== current.slug) given.slug = slug.value.trim();
    let saved = await send({ url }, current ? 'PATCH' : 'POST', current ? `articles/${current.id}` : `publications/${publication}/articles`, given);
    try {
      const image = await newPicture(saved.first_page);
      if (image !== undefined) {
        const body = new FormData();
        if (image) body.set('image', image, 'image.jpg');
        if (image && picture.value === 'page') body.set('page', saved.first_page);
        saved = await send({ url }, 'POST', `articles/${saved.id}/image`, body);
      }
    } catch (error) {
      // The article itself is saved, and can do without.
      console.error(error);
      message = words.no_picture;
    }
    if (current) articles.splice(articles.indexOf(current), 1);
    articles.push(saved);
    list();
    edit(null);
    status.textContent = message;
  } catch (error) {
    errors = error.fields ?? {};
    status.textContent = explain(error, words);
  } finally {
    fields.disabled = false;
  }
  activeElement?.focus();
  wrong(errors);
});

list();
edit(null);
if (!version) picture[1].disabled = true;
fields.disabled = false;
