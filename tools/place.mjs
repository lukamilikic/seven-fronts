// Finds room on the map for every province's unit, name and supply center, so that nothing covers anything else.
// Used by draw-map.mjs. The same input always gives the same layout.
const UNIT = [-17, -13, 17, 13]; // the larger of the two pieces, drawn around its spot
const LINE = 11.5;
const EDGE = 16;
const SEED = 7; // after a change to the map, try others until draw-map.mjs reports nothing covered and no codes
const wide = (text, wet) => [...text].reduce((sum, c) => sum + ("iIl.,'".includes(c) ? 3.3 : "mwMW".includes(c) ? 9 : c === " " ? 3 : c < "a" ? 7.4 : 6), 0) * (wet ? 0.94 : 1);

/** The box around a name whose first baseline is at `y`. */
export const nameBox = ({ lines, at: [x, y] }, wet) => {
  const half = Math.max(...lines.map((l) => wide(l, wet))) / 2 + 1;
  return [x - half, y - 9, x + half, y + 2.5 + (lines.length - 1) * LINE];
};
/** A center is a tag with its owner's letters, and a star before them where a power started. */
export const centerBox = ([x, y], home) => [x - (home ? 14 : 9), y - 6.5, x + (home ? 14 : 9), y + 6.5];
export const unitBox = ([x, y]) => [x + UNIT[0], y + UNIT[1], x + UNIT[2], y + UNIT[3]];
export const overlap = (a, b, gap = 0) => Math.max(0, Math.min(a[2], b[2]) - Math.max(a[0], b[0]) + gap) * Math.max(0, Math.min(a[3], b[3]) - Math.max(a[1], b[1]) + gap);

const splits = (name) => {
  const words = name.split(" ");
  return [[name], ...words.slice(1).map((_, i) => [words.slice(0, i + 1).join(" "), words.slice(i + 1).join(" ")])];
};

/**
 * @param items  { id, name, code, wet, center, home, cells: [x, y, room][] } per province
 * @param owner  (x, y) => id of the province there, or undefined
 */
export function place(items, owner, W, H) {
  const wet = new Set([undefined, ...items.filter((it) => it.wet).map((it) => it.id)]);
  let seed = SEED;
  const random = () => { seed = (seed * 1103515245 + 12345) % 2147483648; return seed / 2147483648; };
  const pick = (list) => list[Math.floor(random() * list.length)];

  /** What this layout costs on its own: names that leave their province, tags outside it, units close to a border. */
  const alone = (it, p) => {
    let cost = (it.best - p.room) * (it.best < 18 ? 14 : 5);
    const box = nameBox(p.name, it.wet);
    if (box[0] < 3 || box[1] < 3 || box[2] > W - 3 || box[3] > H - 3) cost += 5000;
    // The frame of the map lies over its edge.
    for (const b of [unitBox(p.at), ...(p.center ? [centerBox(p.center, it.home)] : [])]) if (b[0] < EDGE || b[1] < EDGE || b[2] > W - EDGE || b[3] > H - EDGE) cost += 5000;
    let away = 0, n = 0;
    for (let x = box[0] + 1; x < box[2]; x += 4)
      for (let y = box[1] + 2; y < box[3]; y += 4) {
        n++;
        const there = owner(Math.round(x), Math.round(y));
        if (there !== it.id) away += there === undefined ? 0.3 : 1;
      }
    cost += (away / n) * (it.wet ? 500 : 230);
    if (p.name.lines[0] === it.code && it.name !== it.code) cost += 400;
    cost += (p.name.lines.length - 1) * 6;
    cost += Math.hypot(p.name.at[0] - p.at[0], (p.name.at[1] - 4 + ((p.name.lines.length - 1) * LINE) / 2 - p.at[1]) * 1.1) * 1.1;
    if (p.center) cost += Math.hypot(p.center[0] - p.at[0], p.center[1] - p.at[1]) * 0.8;
    return cost;
  };
  const boxes = (it, p) => [unitBox(p.at), nameBox(p.name, it.wet), ...(p.center ? [centerBox(p.center, it.home)] : [])];
  const clash = (a, b) => { let sum = 0; for (const p of a) for (const q of b) { const o = overlap(p, q, 1.5); if (o) sum += 260 + o * 6; } return sum; };
  const inside = (p) => clash(p.boxes.slice(0, 1), p.boxes.slice(1)) + (p.boxes[2] ? clash([p.boxes[1]], [p.boxes[2]]) : 0);

  const propose = (it, old) => {
    const fresh = !old || random() < 0.35;
    const spot = fresh ? pick(random() < 0.5 ? it.roomy : it.cells) : pick(it.cells.filter((c) => Math.hypot(c[0] - old.at[0], c[1] - old.at[1]) < 7));
    const [x, y, room] = !fresh && random() < 0.4 ? [...old.at, old.room] : spot;
    const texts = [...splits(it.name), ...(random() < 0.3 ? [[it.code]] : [])];
    const lines = !old || random() < 0.4 ? pick(texts) : old.name.lines;
    const tall = (lines.length - 1) * LINE, half = Math.max(...lines.map((l) => wide(l, it.wet))) / 2;
    const at = pick([[x, y + 24], [x, y + 24], [x, y - 17 - tall], [x + 20 + half, y + 4 - tall / 2], [x - 20 - half, y + 4 - tall / 2], [x + (random() - 0.5) * 50, y + 24 + random() * 14], [x + (random() - 0.5) * 50, y - 17 - tall - random() * 10]]);
    const p = { at: [x, y], room, name: { lines, at: at.map(Math.round) } };
    if (it.center) {
      const w = it.home ? 14 : 9;
      const fits = it.cells.filter((c) => c[2] >= 5);
      const from = fits.length ? fits : it.cells;
      p.center = random() < 0.6 ? pick([[x + 19 + w, y - 5], [x + 19 + w, y + 4], [x - 19 - w, y - 5], [x, y - 21], [x + 12, y - 21], [x - 12, y - 21], [x, y + 21]]) : pick(from).slice(0, 2);
      p.center = p.center.map(Math.round);
      // An island smaller than its own tag may have it in the water beside it.
      const there = owner(...p.center);
      if (it.best < 9 ? there !== it.id && !wet.has(there) : !it.held.has(`${p.center}`)) p.center = pick(from).slice(0, 2);
    }
    p.boxes = boxes(it, p);
    p.cost = alone(it, p) + inside(p);
    return p;
  };

  for (const it of items) {
    it.best = Math.max(...it.cells.map((c) => c[2]));
    it.held = new Set(it.cells.filter((c) => c[2] >= Math.min(5, it.best - 1)).map((c) => `${c[0]},${c[1]}`));
    // A unit needs its middle well inside. Small provinces give what they have.
    it.roomy = it.cells.filter((c) => c[2] >= Math.min(14, it.best * 0.8));
    if (it.roomy.length > 900) it.roomy = it.roomy.filter((_, i) => i % Math.ceil(it.roomy.length / 900) === 0);
    it.p = Array.from({ length: 60 }, () => propose(it)).reduce((a, b) => (b.cost < a.cost ? b : a));
  }
  const close = items.map((a) => items.filter((b) => b !== a && Math.hypot(a.p.at[0] - b.p.at[0], a.p.at[1] - b.p.at[1]) < 260));
  const against = (i, p) => close[i].reduce((sum, b) => sum + clash(p.boxes, b.p.boxes), 0);
  const rounds = 260;
  for (let r = 0; r < rounds; r++) {
    const heat = 90 * (1 - r / rounds) ** 2;
    items.forEach((it, i) => {
      for (let n = 0; n < 5; n++) {
        const p = propose(it, it.p);
        const change = p.cost + against(i, p) - it.p.cost - against(i, it.p);
        if (change < 0 || (heat > 0.5 && random() < Math.exp(-change / heat))) it.p = p;
      }
    });
  }
  return Object.fromEntries(items.map((it) => {
    const { at, name, center } = it.p;
    // Without a unit the name may move into the empty spot, if it still clears everything around it.
    const tall = (name.lines.length - 1) * LINE;
    const rest = { lines: name.lines, at: [at[0], Math.round(at[1] + 4 - tall / 2)] };
    const box = nameBox(rest, it.wet);
    const others = [...(center ? [centerBox(center, it.home)] : []), ...items.filter((b) => b !== it).flatMap((b) => b.p.boxes)];
    return [it.id, { spot: at, lines: name.lines, name: name.at, ...(center ? { center } : {}), rest: others.some((o) => overlap(box, o, 1)) ? name.at : rest.at }];
  }));
}
