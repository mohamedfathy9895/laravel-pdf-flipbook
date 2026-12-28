// The page with the videos of a publication: see resources/views/videos.blade.php.
const same = new URL(import.meta.url).search;
const [{ send, upload }, { fromServer, openPdf }, { explain, make, mark }] = await Promise.all(
  ['uploader', 'flipbook', 'forms'].map((name) => import(`./${name}.js${same}`)),
);

const form = document.querySelector('form');
if (form) {
  const { url, publication, version, pages, videos, words } = JSON.parse(form.dataset.flipbook);
  const { title, from, address, file, page, fields, ...others } = Object.fromEntries(['title', 'from', 'address', 'file', 'page', 'fields', 'x', 'y', 'width', 'height'].map((name) => [name, form.elements[name]]));
  const FIELDS = { title, address, file, page, ...others };
  const PLACE = ['x', 'y', 'width', 'height'];
  const find = (id) => document.getElementById(id);
  const [status, paper, bar] = ['status', 'paper', 'progress'].map(find);
  /** The smallest side, in percent of the page. */
  const LEAST = 2;
  let current = null;

  const percent = (share) => String(Math.round(share * 1000) / 10);
  const place = () => PLACE.map((name) => Number(others[name].value) || 0);
  const setPlace = (numbers) => {
    PLACE.forEach((name, i) => { others[name].value = String(Math.round(numbers[i] * 10) / 10); });
    draw();
  };

  // The page, with its videos on it.
  const pdf = openPdf(fromServer(`${url.replace(/\/$/, '')}/versions/${version}/source`));
  pdf.catch((error) => { console.error(error); paper.textContent = words.no_page; });
  const area = make('div', '', { className: 'area' });
  let canvas = null;
  let turn = 0;

  async function showPage() {
    const mine = ++turn;
    const number = Number(page.value);
    try {
      const { document: opened } = await pdf;
      if (mine !== turn || !Number.isInteger(number) || number < 1 || number > opened.numPages) return;
      const drawn = await opened.getPage(number);
      const viewport = drawn.getViewport({ scale: 1000 / drawn.getViewport({ scale: 1 }).width });
      const next = Object.assign(document.createElement('canvas'), { width: Math.round(viewport.width), height: Math.round(viewport.height) });
      await drawn.render({ canvas: next, viewport }).promise;
      if (mine !== turn) return;
      canvas?.remove();
      canvas = next;
      paper.dataset.page = String(number);
      paper.replaceChildren(canvas);
      draw();
    } catch (error) {
      console.error(error);
    }
  }

  /** The other videos of this page, and the place that is being chosen. */
  function draw() {
    if (!canvas) return;
    const lay = (box, [x, y, width, height]) => {
      Object.entries({ left: x, top: y, width, height }).forEach(([name, value]) => box.style.setProperty(name, `${value}%`));
      return box;
    };
    paper.querySelectorAll('.other').forEach((box) => box.remove());
    for (const video of videos) {
      if (video !== current && video.page === Number(page.value)) paper.append(lay(make('div', video.title, { className: 'other', dir: 'auto' }), PLACE.map((name) => video[name] * 100)));
    }
    paper.append(lay(area, place()));
  }

  let start = null;
  const at = ({ clientX, clientY }) => {
    const { left, top, width, height } = canvas.getBoundingClientRect();
    return [clientX - left, clientY - top].map((value, i) => Math.min(100, Math.max(0, value / [width, height][i] * 100)));
  };
  paper.addEventListener('pointerdown', (event) => {
    if (!canvas || fields.disabled || !event.isPrimary || event.button !== 0) return;
    start = at(event);
    paper.setPointerCapture(event.pointerId);
    event.preventDefault();
  });
  paper.addEventListener('pointermove', (event) => {
    if (!start) return;
    const now = at(event);
    const size = [0, 1].map((i) => Math.max(LEAST, Math.abs(now[i] - start[i])));
    setPlace([...[0, 1].map((i) => Math.min(100 - size[i], start[i], now[i])), ...size]);
  });
  for (const end of ['pointerup', 'pointercancel']) paper.addEventListener(end, () => { start = null; });

  function list() {
    videos.sort((a, b) => a.page - b.page || a.y - b.y || a.id - b.id);
    find('none').hidden = videos.length > 0;
    find('videos').replaceChildren(...videos.map((video) => {
      const about = make('p', '', { className: 'about' });
      about.append(
        make('span', words.page.replace(':page', video.page)),
        make('span', { youtube: 'YouTube', vimeo: 'Vimeo', file: video.ready ? words.file : words.missing }[video.provider]),
        make('button', words.edit, { className: 'plain', ariaLabel: `${words.edit}: ${video.title}` }, () => { edit(video); title.focus(); }),
        make('button', words.remove, { className: 'plain', ariaLabel: `${words.remove}: ${video.title}` }, () => remove(video)),
      );
      const item = document.createElement('li');
      item.append(make('h3', video.title, { dir: 'auto' }), about);
      return item;
    }));
  }

  function edit(video) {
    const before = page.value;
    current = video;
    form.reset();
    title.value = video?.title ?? '';
    from.value = video?.provider === 'file' ? 'file' : 'address';
    address.value = video?.address ?? '';
    // The next one is probably on the same page.
    page.value = video?.page ?? (before || 1);
    find('editing').textContent = video ? words.change : words.new;
    find('stop').hidden = !video;
    status.textContent = '';
    mark(FIELDS, {}, () => '');
    follow();
    PLACE.forEach((name, i) => { others[name].value = video ? percent(video[name]) : [25, 35, 50, 20][i]; });
    void showPage();
  }

  function follow() {
    find('addressed').hidden = from.value !== 'address';
    find('chosen').hidden = from.value !== 'file';
  }

  async function remove(video) {
    if (!confirm(words.confirm.replace(':title', video.title))) return;
    try {
      await send({ url }, 'DELETE', `videos/${video.id}`);
      videos.splice(videos.indexOf(video), 1);
      if (current === video) edit(null); else draw();
      list();
      status.textContent = words.removed;
      title.focus();
    } catch (error) {
      status.textContent = explain(error, words);
    }
  }

  const keep = (video) => {
    const known = videos.findIndex(({ id }) => id === video.id);
    if (known >= 0) videos[known] = video; else videos.push(video);
    list();
    return video;
  };

  form.addEventListener('change', ({ target }) => {
    if (target.name === 'from') follow();
    if (target === page) void showPage();
  });
  form.addEventListener('input', ({ target }) => { if (PLACE.includes(target.name)) draw(); });
  find('stop').addEventListener('click', () => { edit(null); title.focus(); });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const [chosen] = file.files;
    const byFile = from.value === 'file';
    const missing = byFile
      ? (chosen || (current?.provider === 'file' && current.ready) ? {} : { file: [] })
      : (address.value.trim() ? {} : { address: [] });
    const { activeElement } = document;
    let reason = null;
    const wrong = (errors) => mark(FIELDS, errors, (name) => (name === 'file' && reason) || words.wrong[name].replace(':pages', pages ?? ''));
    wrong(missing);
    if (Object.keys(missing).length) {
      status.textContent = words.errors.fields;
      return;
    }
    fields.disabled = true;
    status.textContent = words.saving;
    let errors = {};
    try {
      const given = { title: title.value.trim(), page: Number(page.value) || null, ...Object.fromEntries(PLACE.map((name, i) => [name, place()[i] / 100])) };
      if (!byFile) given.address = address.value.trim();
      let saved = keep(await send({ url }, current ? 'PATCH' : 'POST', current ? `videos/${current.id}` : `publications/${publication}/videos`, given));
      // Should the upload fail, trying again must not add another one.
      current = saved;
      if (byFile && chosen) {
        status.textContent = words.uploading;
        bar.hidden = false;
        bar.value = 0;
        saved = keep(await upload(chosen, { url, video: saved.id, onProgress: (share) => { bar.value = share; } }));
      }
      edit(null);
      status.textContent = words.saved;
    } catch (error) {
      errors = error.fields ?? {};
      if (['not_a_video', 'too_large', 'empty'].includes(error.code)) {
        errors = { file: [] };
        reason = error.message;
        status.textContent = words.errors.fields;
      } else {
        status.textContent = explain(error, words);
      }
    } finally {
      fields.disabled = false;
      bar.hidden = true;
    }
    activeElement?.focus();
    wrong(errors);
  });

  list();
  edit(null);
  fields.disabled = false;
}
