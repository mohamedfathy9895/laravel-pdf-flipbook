// The page with statistics: see resources/views/statistics.blade.php. Tables hold the same numbers.
for (const bar of document.querySelectorAll('[data-height]')) {
  const part = bar.firstElementChild;
  part.style.height = `${bar.dataset.height}%`;
  part.hidden = bar.dataset.height === '0';
}

// What a mark stands for, beside it.
const tip = document.createElement('div');
tip.className = 'tip';
tip.hidden = true;
tip.setAttribute('aria-hidden', 'true');
document.body.append(tip);
const show = (mark) => {
  tip.hidden = !mark;
  if (!mark) return;
  tip.textContent = mark.dataset.tip;
  const at = mark.getBoundingClientRect();
  const { width, height } = tip.getBoundingClientRect();
  tip.style.left = `${Math.max(4, Math.min(document.documentElement.clientWidth - width - 4, at.left + (at.width - width) / 2))}px`;
  tip.style.top = `${Math.max(4, at.top - height - 6)}px`;
};
for (const kind of ['pointerover', 'focusin']) document.addEventListener(kind, ({ target }) => show(target.closest('[data-tip]')));
for (const kind of ['pointerleave', 'focusout']) document.addEventListener(kind, () => show(null));
document.addEventListener('scroll', () => show(null), { passive: true });
document.addEventListener('keydown', ({ key }) => { if (key === 'Escape') show(null); });

for (const form of document.querySelectorAll('form[data-confirm]')) {
  form.addEventListener('submit', (event) => { if (!confirm(form.dataset.confirm)) event.preventDefault(); });
}
