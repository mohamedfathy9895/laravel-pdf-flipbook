// Drawings for the sample magazines, made by calculation: nobody else's
// pictures are in this repository.

/** The same numbers every time. */
function chance(seed) {
  let a = seed;
  return () => {
    a = (a + 0x6d2b79f5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

/** A line of hills, closed below. It is wider than the picture, so that it can be moved. */
function hills(random, width, height, top, rough) {
  const waves = Array.from({ length: 5 }, (_, i) => [rough / (i + 1), ((i + 1) * (0.7 + random()) * Math.PI * 2) / width, random() * 7]);
  let path = `M${-width} ${height * 2}`;
  for (let x = -width; x <= width * 2; x += 8) path += `L${x} ${(top + waves.reduce((sum, [size, speed, start]) => sum + Math.sin(x * speed + start) * size, 0)).toFixed(1)}`;
  return `${path}L${width * 2} ${height * 2}Z`;
}

const svg = (width, height, inside) => `<svg viewBox="0 0 ${width} ${height}" preserveAspectRatio="xMidYMid slice" aria-hidden="true">${inside}</svg>`;

/** A river valley. */
export function valley({ seed = 1, width = 800, height = 1040, sky = ['#f6c78b', '#f3e3c3'], sun = '#e8604c', land = ['#a9bfa6', '#7da08e', '#4d7f78', '#2c5f61', '#173f45'], horizon = 0.42, river = '#f3e3c3' }) {
  const random = chance(seed);
  const at = height * horizon;
  const layers = land.map((colour, i) => `<path d="${hills(random, width, height, at + ((height - at) * i) / (land.length + 0.4), 34 - i * 4)}" fill="${colour}"/>`);
  let left = `M${width * 0.56} ${at + 60}`;
  let right = '';
  for (let i = 0; i <= 40; i++) {
    const y = at + 60 + ((height - at) * i) / 40;
    const middle = width * 0.56 + Math.sin(i / 5.2) * (30 + i * 5);
    const half = 1.5 + i * i * 0.09;
    left += `L${(middle - half).toFixed(1)} ${y.toFixed(1)}`;
    right = `L${(middle + half).toFixed(1)} ${y.toFixed(1)}${right}`;
  }
  const birds = Array.from({ length: 7 }, () => {
    const [x, y, size] = [width * (0.12 + random() * 0.5), at * (0.35 + random() * 0.45), 7 + random() * 9];
    return `<path d="M${x} ${y}q${size / 2} ${-size / 1.6} ${size} 0q${size / 2} ${-size / 1.6} ${size} 0" fill="none" stroke="#173f45" stroke-width="2" stroke-linecap="round"/>`;
  });
  return svg(width, height, `<defs><linearGradient id="s${seed}" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${sky[0]}"/><stop offset="1" stop-color="${sky[1]}"/></linearGradient></defs>
    <rect width="${width}" height="${height}" fill="url(#s${seed})"/><circle cx="${width * 0.68}" cy="${at * 0.78}" r="${width * 0.12}" fill="${sun}"/>
    ${layers.slice(0, 2).join('')}<path d="${left}${right}Z" fill="${river}" opacity=".9"/>${layers.slice(2).map((layer, i) => `<g transform="translate(${i % 2 ? width * 0.42 : -width * 0.5} ${60 + i * 26})">${layer}</g>`).join('')}${birds.join('')}`);
}

/** A leaning reed bed at night. */
export function reeds({ seed = 5, width = 800, height = 1040, night = '#12343b', moon = '#f3e3c3', colours = ['#2c5f61', '#4d7f78', '#e8604c', '#e0a458'] }) {
  const random = chance(seed);
  const stars = Array.from({ length: 70 }, () => `<circle cx="${random() * width}" cy="${random() * height * 0.6}" r="${0.6 + random() * 1.6}" fill="${moon}" opacity="${0.3 + random() * 0.6}"/>`);
  const stems = Array.from({ length: 90 }, (_, i) => {
    const [x, tall, lean] = [random() * width * 1.1 - 40, height * (0.25 + random() * 0.45), 20 + random() * 60];
    const colour = colours[Math.floor(random() * colours.length)];
    const head = i % 4 === 0 ? `<ellipse cx="${x + lean}" cy="${height - tall}" rx="6" ry="24" transform="rotate(14 ${x + lean} ${height - tall})" fill="${colour}"/>` : '';
    return `<path d="M${x} ${height}Q${x} ${height - tall / 2} ${x + lean} ${height - tall}" fill="none" stroke="${colour}" stroke-width="${2 + random() * 4}" stroke-linecap="round"/>${head}`;
  });
  return svg(width, height, `<rect width="${width}" height="${height}" fill="${night}"/>${stars.join('')}<circle cx="${width * 0.3}" cy="${height * 0.24}" r="${width * 0.11}" fill="${moon}"/><circle cx="${width * 0.345}" cy="${height * 0.225}" r="${width * 0.1}" fill="${night}"/>${stems.join('')}`);
}

/** Boats with one sail on still water. */
export function boats({ seed = 9, width = 800, height = 520, sky = '#f3e3c3', water = '#4d7f78', sails = ['#e8604c', '#fffaf0', '#e0a458'] }) {
  const random = chance(seed);
  const at = height * 0.55;
  const ripples = Array.from({ length: 40 }, () => {
    const [x, y, wide] = [random() * width, at + 14 + random() * (height - at - 20), 20 + random() * 90];
    return `<path d="M${x} ${y}h${wide}" stroke="${sky}" stroke-width="2" opacity="${0.15 + random() * 0.35}" stroke-linecap="round"/>`;
  });
  const fleet = sails.map((colour, i) => {
    const [x, size] = [width * (0.2 + i * 0.29), 1.15 - (i % 2) * 0.4];
    return `<g transform="translate(${x} ${at + 26 + (i % 2 ? -14 : 24)}) scale(${size})"><path d="M-8 -150Q74 -90 60 -14L-8 -20Z" fill="${colour}"/><path d="M-10 -160V0" stroke="#173f45" stroke-width="5"/><path d="M-62 -6H70Q52 22 14 22H-34Q-56 18 -62 -6Z" fill="#173f45"/></g>`;
  });
  return svg(width, height, `<rect width="${width}" height="${height}" fill="${sky}"/><circle cx="${width * 0.82}" cy="${height * 0.22}" r="46" fill="#e8604c"/><path d="${hills(random, width, height, at - 46, 16)}" fill="#a9bfa6"/><rect y="${at}" width="${width}" height="${height - at}" fill="${water}"/>${ripples.join('')}${fleet.join('')}`);
}

/** Round loaves, seen from above. */
export function bread({ width = 800, height = 520, table = '#e0a458' }) {
  const loaf = (x, y, size, turn) => `<g transform="translate(${x} ${y}) rotate(${turn}) scale(${size})"><circle r="120" fill="#8a4b2a"/><circle r="108" fill="#c67a3f"/><path d="M-70 -40Q0 -80 70 -40M-86 6Q0 -36 86 6M-70 52Q0 14 70 52" fill="none" stroke="#f3dcb4" stroke-width="13" stroke-linecap="round"/></g>`;
  const grains = Array.from({ length: 46 }, (_, i) => `<ellipse cx="${(i * 173) % width}" cy="${(i * 97 + 40) % height}" rx="8" ry="4" transform="rotate(${i * 47} ${(i * 173) % width} ${(i * 97 + 40) % height})" fill="#f3dcb4"/>`);
  return svg(width, height, `<rect width="${width}" height="${height}" fill="${table}"/>${grains.join('')}${loaf(250, 280, 1.25, -12)}${loaf(570, 200, 0.95, 24)}${loaf(650, 420, 0.7, 70)}`);
}

/** A heron that waits. */
export function heron({ width = 800, height = 1040, ground = '#a9bfa6', bird = '#173f45' }) {
  return svg(width, height, `<rect width="${width}" height="${height}" fill="${ground}"/><circle cx="560" cy="300" r="190" fill="#f3e3c3"/><rect y="800" width="${width}" height="240" fill="#4d7f78"/>
    <path d="M396 800V560M440 800V566" stroke="${bird}" stroke-width="9"/><path d="M300 520Q330 420 450 430Q560 450 610 600Q520 560 430 580Q330 590 300 520Z" fill="${bird}"/><path d="M325 500Q250 420 320 340Q370 285 330 235" fill="none" stroke="${bird}" stroke-width="26" stroke-linecap="round"/><path d="M345 215Q325 190 290 205L170 238L300 246Q335 262 345 215Z" fill="${bird}"/><path d="M340 212Q400 190 440 214" fill="none" stroke="${bird}" stroke-width="7" stroke-linecap="round"/><circle cx="312" cy="222" r="5" fill="#f3e3c3"/>
    ${Array.from({ length: 7 }, (_, i) => `<path d="M${330 - i * 26} ${824 + i * 26}h${170 + i * 52}" stroke="#f3e3c3" stroke-width="4" opacity="${0.7 - i * 0.09}" stroke-linecap="round"/>`).join('')}`);
}
