// Draws the map: writes web/resources/js/map-shapes.json from data/map.json and the seed points below.
//   node tools/draw-map.mjs          (needs `npm install` in web/ first)
// World outlines are Natural Earth data (public domain, from the world-atlas package). Every province
// border is ours: land and sea are split by distance to the seeds, with a stretch that enlarges Europe.
import { readFileSync, writeFileSync } from "node:fs";
import { centerBox, nameBox, overlap, place, unitBox } from "./place.mjs";
const read = (p) => JSON.parse(readFileSync(new URL(p, import.meta.url)));
const map = read("../data/map.json");
const W = 1600, H = 1000;

// Longitude and latitude to pixels: straight lines between these points.
// Western Europe gets the most room, because most of the small provinces are there.
const X = [[-128, 0], [-60, 235], [-14, 370], [-6, 448], [18, 790], [45, 1030], [100, 1245], [150, 1577], [158, 1600]];
const Y = [[74, 0], [59, 165], [42, 440], [35, 540], [10, 700], [-42, 1000]];
const between = (t, v, a, b) => {
  let i = 1;
  while (i < t.length - 1 && (t[i][a] - v) * Math.sign(t[1][a] - t[0][a]) < 0) i++;
  const [p, q] = [t[i - 1], t[i]];
  return p[b] + ((v - p[a]) / (q[a] - p[a])) * (q[b] - p[b]);
};
const px = (lon) => between(X, lon, 0, 1), py = (lat) => between(Y, lat, 0, 1);

// Seed points as "longitude latitude". "." is land or water that nobody can enter.
const LAND = {
  NYC: "-75 41, -78 36, -80 38.5, -71 44, -83 41", GUL: "-90 32, -79 34, -97 31, -82 30, -94 37, -86 35", CAL: "-112 40, -105 43, -120 45, -120 37, -100 46",
  CAN: "-75 50, -66 47, -85 50, -97 51.5, -60 53, -56 49, -108 51.5", CAM: "-102 23, -110 30, -113.5 30.5, -98 18, -90 15.5, -84 11, -80 8.5",
  BRA: "-50 -10, -58 -4, -43 -18, -60 4, -53 4, -52 -28, -38 -9",
  LON: "0 52, -4.4 51.9, -1.5 51, -3 51", SCO: "-4 56.5, -3.5 58, -2.5 54.6, -3.8 52.7",
  PAR: "2.5 49, 4 48, 2 47.5", AQU: "0 45, -1 47, -3 48.2, 0 43.6", PRO: "5 44.5, 3 43.8, 8.3 44.2, 9.1 42.1", IBE: "-4 40, -8 39.5, -1 41.5, -5 37.5, -8 43",
  LOW: "5 52.3, 6.6 52.9, 4.5 50.6", RHI: "7.4 49.6, 7.3 51.2, 8.7 48.3", BAV: "11.5 48.6, 10.4 50, 11.4 47.2", HAM: "9.5 53.2, 7.5 52.8, 9.5 54.6, 9.5 52, 11.5 53.7", BER: "13.3 52.4, 12.5 51.3, 16 53.7, 16 51.8, 14 51",
  VIE: "16 48, 19.5 47, 19 48.7, 15 49.6, 14.5 47.4", DEN: "9.3 56, 11.7 55.4", NOR: "8.5 60.5, 13 65.3, 14.5 66.8, 17.5 68.5, 20 69.3, 11.8 64.3, 10.5 63.5, 15.5 68, 24.5 69.8", SWE: "15 60, 14 57, 16 64, 20.5 67.2", FIN: "26 62, 27 66.5, 24 61",
  POL: "20 52, 24.5 52.8, 23.5 50, 21 54, 23.5 48.7, 27.5 53", ROM: "25 45.3, 25.5 42.7, 28 47, 22.5 46.5", BAL: "20 43.5, 16 44.5, 14.8 45.8, 22 39.5, 24.5 41.2, 26 41, 20 41, 25 35.2",
  MIL: "9.5 45.4, 13.2 45.9, 11.5 45.6, 11 44.6", RME: "12.3 42.4, 15 41, 16.3 39, 14 37.5, 9 40",
  LEN: "31 59.3, 26 58.8, 25 56.8, 40 61, 47 61.3", MUR: "34 67.5, 38 63.8, 45 66", MOS: "37 55.7, 32 54.5, 44 57, 51 58.6, 57 59.5", UKR: "31 49.3, 35.5 48.5, 28 50.5, 34.3 45.3",
  CAU: "45 41.5, 42 44.3, 46.5 43.3, 40 46", VOL: "46 50.5, 51 53.5, 47 47.7, 43 51.5, 56 54", CAS: "65 43, 70 48.5, 59 41, 62 49.5, 76 45",
  SIB: "65 57.5, 80 57, 95 57, 108 55, 106 49, 106 46.3, 118 57", VLA: "134.5 44.5, 131.6 43.3, 137 50, 140 54, 133 58, 142.8 50, 145 61",
  MOR: "-7 31.5, -10 27.5, -3 33.8", ALG: "2 35, 3 32, 0 29, 3 25", TUN: "9.5 35, 9.7 32, 10.9 32.6, 10.3 31", TRI: "14 31, 19 29.5, 16 28.5, 23 31, 12 32, 11.3 30.5", EGY: "30 28, 32 24, 28 30, 32 19, 34 29.7",
  WAF: "-5 12, 5 9, 8 14, -12 20, 14 5, 19 9, -4 18, 2 20", EAF: "38 8, 35 1, 33 12, 45 6, 28 6, 38 -5, 48 9", SAF: "24 -29, 25 -14, 15 -13, 35 -18, 19 -3, 26 -3",
  TUR: "33 39, 28.5 39, 40 39.5, 27.4 41.2, 43 38", LEV: "38 34.5, 35.5 32, 37 31, 40 35.5", ARA: "44 25, 54 21, 45 16, 38 28, 47 28.8, 35.3 29", PER: "53 32, 60 34, 46 32.5, 65 34, 58 28, 47.5 36, 64 27",
  BOM: "73 20, 71 26, 76.3 11, 76.8 9, 76 29, 76 16", BEN: "87 24, 84 20, 80 16, 79.4 11, 78.4 9.3, 92 25, 80 26", BUR: "96 21, 95 17, 97 25, 98.6 13, 98.9 11.5, 98.7 10", MAL: "102 4.5, 99.3 8.5, 101 6, 99 9.3", IDC: "105 16, 107 12.5, 101 15.5, 104 21, 103 19, 99.8 12.8",
  SCH: "112 24, 118 24.6, 108 23.2, 116 24, 109.8 19.2", WCH: "88 42, 97 38.5, 103 31, 102 26, 107 32, 82 43, 105 28", ECH: "119 32, 115 29.5, 112.5 31, 118 27, 113 28", NCH: "115 38, 111 36, 118 36.4, 111 42, 105 40.5, 114 34.5",
  MAN: "125 45, 122 42, 127 47, 123 47.5", KOR: "127.8 36.8, 130 42.4, 126.7 39.3, 129 41.5", TOK: "139 36, 136.8 35.5, 140.5 39.5, 143 43.3", KYU: "131 32.8, 133.6 33.8, 132 34.9, 134.3 35.2",
  FOR: "121 23.8", PHI: "121 16, 125 8, 123 10.5, 125 12, 118.5 9.8, 122.6 11", EIN: "114 0, 101 0, 110 -7.2, 120.5 -3, 138 -4.5, 124 -9, 105 -3.5, 129 -3.2, 144 -6, 128 1, 118 -8.6, 123 0.6", AUS: "134 -25, 118 -28, 146 -32, 146 -20, 147 -42",
  ".": "-88 45.3, -84 45, -89 42.8, -88.5 41.5, -115 58, -124 54, -100 60, -73 3, -70 -14, -65 -30, -66 6, -57 -28, -74 8, -63 -18, -8 53, 8 46.7, 12.9 46.9, 53 63.5, 60 65, 70 65, 90 68, 110 68, 125 66, 48 65, 57 62.5, 10.5 26.5, 10 28.8, 14 23, 20 22.5, 25 23, 26 17, 22 25, 7 20, " +
    "89 32, 81 34, 74 37.5, 95 31, 85 29, 78 32, 97 29, 86 48.5, 92 48, 98 48.5, 99.5 45, 117 48.5, 124 52, 130 49.7, 134 48, 131.8 45.6, 131 44.6, 130.4 43.6, 121 52.5, 113 47.5",
};
const SEA = {
  NWA: "-50 30, -50 20, -47 12, -46 5, -55 43, -73 37.8, -66 40, -50 53, -45 47, -60 58", NEA: "-20 47, -11 48, -9 44.5, -11 54, -25 54, -5 54.3, -5.6 52.6", MAT: "-32 27, -38 4, -30 2, -15 36, -25 16, -40 32, -13 30, -20 10", SAT: "-20 -18, 0 -20, -35 -33, -8 -4, 8 -30, -30 -8",
  CRB: "-75 15, -75 35.6, -75.5 34.4, -78 32.8, -90 25, -65 21, -55 13, -73 26, -83 20", ARC: "20 72.5, 35 71.5, 50 71, 38 66", NWS: "-3 65, -5 59.5, 3 68, -15 62, -28 62", NTH: "3 56, 9.5 57.9, 10.6 58.8, 0 59, 3 53.4", BLS: "19 57, 11.8 56.8, 20 61.5, 24 59.7, 14 54.8, 22 64.5", CHN: "-2 49.9, -5.2 51, 1.8 50.8, 2.3 51.1, -5 49.6, 0.5 50.2",
  WME: "5 39.5, 0 37.5, 7 42.8, 9.9 42.6, -3 36", CME: "18 36, 17.5 41.7, 13 35, 14 44, 19 33, 12 39.5", EME: "29 34, 24 37, 25 39.3, 32 32.5, 34 35", BLK: "34 43, 29.5 43, 38 43, 36.5 46",
  RED: "38 20, 45 11.9, 35 27, 42 14", ARB: "63 15, 52 5, 52.5 12.5, 49.5 12.3, 54 9, 58 24, 70 10, 51 28, 66 22", BOB: "88 14, 91 7, 96 9, 90 3, 82 6, 97 8", SIO: "75 -25, 105 -9.5, 99 -4, 96 0, 94.6 5, 50 -28, 100 -20, 60 -8, 38 -35, 118 -36, 90 -10, 45 -12",
  JAV: "112 -4.8, 127 -5.5, 107 -2, 122 3.5, 130 -10, 133 3, 119 -5, 135 -9.5, 103.8 1.2, 100 3.8, 98.4 5", SCS: "114 14, 104.5 5.5, 110 8, 117 19, 109 18, 107 20, 119 11", ECS: "125 30, 119.8 24.8, 122.5 36, 120 39, 123 27", SOJ: "135 40, 139 45, 130.5 38, 140 48", PHS: "132 20, 123 23.3, 141 30, 138 12, 143.5 38, 128 26, 130 9",
  ".": "152 0, 155 20, 156 35, 150 48, 148 56, 155 -20, 155 10, 150 -8, 152 40, 152 -33, 130 -41, 147 45, 60 72, 72 73, 90 74, -83 60, -88 58, -80 56, -60 66, -52 62",
};

// ---- outlines onto the grid ----
const atlas = read("../web/node_modules/world-atlas/countries-50m.json");
const { scale: k, translate: t } = atlas.transform;
const arcs = atlas.arcs.map((arc) => {
  let x = 0, y = 0;
  return arc.map(([dx, dy]) => [(x += dx) * k[0] + t[0], (y += dy) * k[1] + t[1]]);
});
const ring = (ids) => ids.flatMap((i, n) => (i < 0 ? [...arcs[~i]].reverse() : arcs[i]).slice(n ? 1 : 0));
const country = new Int16Array(W * H); // 0 is water
atlas.objects.countries.geometries.forEach((g, c) => {
  const rings = (g.type === "Polygon" ? [g.arcs] : g.arcs ?? []).flat().map((r) => {
    // An outline that crosses the date line jumps from 180 to -180: carry on past 180 instead.
    let turn = 0;
    const pts = ring(r).map(([lon, lat], i, all) => {
      if (i && Math.abs(lon - all[i - 1][0]) > 180) turn += lon < 0 ? 360 : -360;
      return [lon + turn, lat];
    });
    const back = pts.some(([lon]) => lon < -181) ? 360 : 0;
    return pts.map(([lon, lat]) => [px(lon + back), py(lat)]);
  });
  const rows = Array.from({ length: H }, () => []);
  for (const r of rings)
    for (let i = 1; i < r.length; i++) {
      let [a, b] = [r[i - 1], r[i]];
      if (a[1] > b[1]) [a, b] = [b, a];
      for (let y = Math.max(0, Math.ceil(a[1] - 0.5)); y + 0.5 < b[1] && y < H; y++) rows[y].push(a[0] + ((y + 0.5 - a[1]) / (b[1] - a[1])) * (b[0] - a[0]));
    }
  rows.forEach((xs, y) => {
    xs.sort((p, q) => p - q);
    for (let i = 0; i + 1 < xs.length; i += 2)
      for (let x = Math.max(0, Math.ceil(xs[i] - 0.5)); x + 0.5 < xs[i + 1] && x < W; x++) country[y * W + x] = c + 1;
  });
});

// ---- regions ----
const names = [...Object.keys(map.provinces), ".land", ".sea"];
const region = new Int16Array(W * H).fill(-1);
const wave = (x, y) => Math.sin(x / 9 + Math.sin(y / 13) * 2) * Math.sin(y / 8 + Math.sin(x / 15) * 2); // makes borders less straight
{
  const dist = new Float64Array(W * H).fill(Infinity);
  const queue = []; // buckets of cells by whole distance
  const push = (i, d, r) => { if (d < dist[i]) { dist[i] = d; region[i] = r; (queue[Math.floor(d * 2)] ??= []).push([i, d]); } };
  for (const [seeds, wet] of [[LAND, false], [SEA, true]])
    for (const [id, points] of Object.entries(seeds))
      for (const point of points.split(",")) {
        const [lon, lat] = point.trim().split(" ").map(Number);
        const [cx, cy] = [Math.round(px(lon)), Math.round(py(lat))];
        let best = -1, near = 15 ** 2; // a seed just off the shore moves to the closest cell of its own kind
        for (let y = Math.max(0, cy - 14); y < Math.min(H, cy + 15); y++)
          for (let x = Math.max(0, cx - 14); x < Math.min(W, cx + 15); x++)
            if ((country[y * W + x] === 0) === wet && (x - cx) ** 2 + (y - cy) ** 2 < near) { near = (x - cx) ** 2 + (y - cy) ** 2; best = y * W + x; }
        if (best < 0) { console.log(`seed ${id} ${point.trim()} is not on ${wet ? "water" : "land"}`); continue; }
        push(best, 0, names.indexOf(id === "." ? (wet ? ".sea" : ".land") : id));
      }
  for (let b = 0; b < queue.length; b++)
    for (const [i, d] of queue[b] ?? []) {
      if (d > dist[i]) continue;
      const x = i % W, y = (i - x) / W;
      for (const [dx, dy] of [[1, 0], [-1, 0], [0, 1], [0, -1], [1, 1], [1, -1], [-1, 1], [-1, -1]]) {
        const [u, v] = [x + dx, y + dy], j = v * W + u;
        if (u < 0 || v < 0 || u >= W || v >= H || (country[i] === 0) !== (country[j] === 0)) continue;
        push(j, d + Math.hypot(dx, dy) * (1 + 0.45 * wave(u, v)) + (country[i] === country[j] ? 0 : 14), region[i]);
      }
    }
}
// Whatever no seed reached: large pieces become scenery, specks join what surrounds them.
for (let start = 0; start < W * H; start++) {
  if (region[start] !== -1) continue;
  const wet = country[start] === 0, cells = [start];
  region[start] = names.length;
  let beside = -1;
  for (const i of cells)
    for (const j of [i % W ? i - 1 : i, (i + 1) % W ? i + 1 : i, i - W, i + W]) {
      if (j < 0 || j >= W * H) continue;
      if (region[j] === -1 && (country[j] === 0) === wet) { region[j] = names.length; cells.push(j); }
      else if (region[j] !== names.length && region[j] !== -1) beside = region[j];
    }
  for (const i of cells) region[i] = cells.length < 60 && beside >= 0 ? beside : names.indexOf(wet ? ".sea" : ".land");
}

// ---- outlines of regions, sharing one smoothed line per border ----
const at = (x, y) => (x < 0 || y < 0 || x >= W || y >= H ? -1 : region[y * W + x]);
const near = new Map(); // corner -> neighboring corners along borders, with the two regions between them
const V = W + 1;
const link = (a, b, p, q) => { for (const [f, g] of [[a, b], [b, a]]) near.set(f, [...(near.get(f) ?? []), { to: g, sides: [p, q] }]); };
for (let y = 0; y <= H; y++)
  for (let x = 0; x <= W; x++) {
    if (x < W && at(x, y - 1) !== at(x, y)) link(y * V + x, y * V + x + 1, at(x, y - 1), at(x, y));
    if (y < H && at(x - 1, y) !== at(x, y)) link(y * V + x, (y + 1) * V + x, at(x - 1, y), at(x, y));
  }
const thin = (pts, eps = 0.7) => {
  if (pts.length < 3) return pts;
  const [a, b] = [pts[0], pts.at(-1)], len = Math.hypot(b[0] - a[0], b[1] - a[1]);
  let far = 0, max = 0;
  pts.forEach((p, i) => {
    const d = len ? Math.abs((b[0] - a[0]) * (a[1] - p[1]) - (a[0] - p[0]) * (b[1] - a[1])) / len : Math.hypot(p[0] - a[0], p[1] - a[1]);
    if (d > max) [max, far] = [d, i];
  });
  return max <= eps ? [a, b] : [...thin(pts.slice(0, far + 1), eps).slice(0, -1), ...thin(pts.slice(far), eps)];
};
const lines = []; // { sides, from, to, pts, length }
const used = new Set();
const walk = (from, step) => {
  const path = [from];
  let prev = from, cur = step.to;
  used.add(`${from},${cur}`).add(`${cur},${from}`);
  while (path.push(cur) && cur !== from && near.get(cur).length === 2) {
    const next = near.get(cur).find((n) => n.to !== prev).to;
    if (used.has(`${cur},${next}`)) break;
    used.add(`${cur},${next}`).add(`${next},${cur}`);
    [prev, cur] = [cur, next];
  }
  let pts = path.map((v) => [v % V, Math.floor(v / V)]);
  for (let n = 0; n < 4; n++) pts = pts.map((p, i) => (i && i < pts.length - 1 ? [0, 1].map((c) => (pts[i - 1][c] + 2 * p[c] + pts[i + 1][c]) / 4) : p));
  lines.push({ sides: step.sides, from, to: path.at(-1), pts: thin(pts), length: path.length - 1 });
};
for (const [v, steps] of near) if (steps.length !== 2) for (const s of steps) if (!used.has(`${v},${s.to}`)) walk(v, s);
for (const [v, steps] of near) if (!used.has(`${v},${steps[0].to}`)) walk(v, steps[0]);

/**
 * One border as a smooth line: curves from middle to middle, so nothing has corners however far one zooms in.
 * Points on even tenths have their middles on whole tenths. That way a border is the same line read from either side.
 */
const text = (pts) => {
  const p = pts.map((q) => q.map((n) => Math.round(n * 5) / 5));
  const middle = (i) => [0, 1].map((c) => Math.round((p[i][c] + p[i + 1][c]) * 5) / 10).join(" ");
  if (p.length < 3) return `L${p.at(-1).join(" ")}`;
  const curves = p.slice(1, -1).map((_, i) => (i ? `T${middle(i + 1)}` : `Q${p[1].join(" ")} ${middle(1)}`)).join("");
  return `L${middle(0)}${curves}L${p.at(-1).join(" ")}`;
};
const start = (pts) => `M${pts[0].map((n) => Math.round(n * 5) / 5).join(" ")}`;
const outline = (r) => {
  const left = lines.filter((l) => l.sides.includes(r));
  let path = "";
  while (left.length) {
    const first = left.pop();
    path += start(first.pts) + text(first.pts);
    let end = first.to;
    while (end !== first.from) {
      const i = left.findIndex((l) => l.from === end || l.to === end);
      if (i < 0) break;
      const [l] = left.splice(i, 1);
      path += text(l.from === end ? l.pts : [...l.pts].reverse());
      end = l.from === end ? l.to : l.from;
    }
    path += "Z";
  }
  return path;
};

// The roomiest spot in each region, for its unit: the cell farthest from any border.
const room = new Float32Array(W * H);
for (const [from, to, s] of [[0, W * H, 1], [W * H - 1, -1, -1]])
  for (let i = from; i !== to; i += s) {
    const x = i % W, y = (i - x) / W;
    const edge = at(x - 1, y) !== region[i] || at(x + 1, y) !== region[i] || at(x, y - 1) !== region[i] || at(x, y + 1) !== region[i];
    let d = edge ? 0 : s === 1 ? Infinity : room[i];
    if (!edge) for (const [dx, dy] of [[-1, 0], [0, -1], [-1, -1], [1, -1]]) d = Math.min(d, room[i + s * (dx + dy * W)] + Math.hypot(dx, dy));
    room[i] = d;
  }
const cells = names.map(() => []);
region.forEach((r, i) => { const x = i % W, y = (i - x) / W; if (room[i] >= 2 && (x + y) % 2 === 0) cells[r].push([x, y, room[i]]); });
const homes = new Set(Object.values(map.powers).flatMap((p) => p.home));
const items = Object.entries(map.provinces).map(([id, p]) => ({ id, name: p.name, code: p.code ?? id, wet: p.type === "sea", center: !!p.center, home: homes.has(id), cells: cells[names.indexOf(id)] }));
const layout = place(items, (x, y) => names[at(x, y)], W, H);
// The roomiest spot of the Low Countries is in the corner between Paris and the Rhineland, where nobody can tell whose it is.
for (const part of ["spot", "name", "rest"]) layout.LOW[part][0] -= 10;

// Two names in one line need a gap, or they read as one: "Korea Sea of Japan". The sea gives way first.
const GAP = 8;
const written = (it, l) => ["name", "rest"].map((part) => nameBox({ lines: l.lines, at: l[part] }, it.wet));
const tooClose = (a, b) => overlap([a[0] - GAP, a[1] + 2, a[2] + GAP, a[3] - 2], b) > 0;
for (const it of [...items].sort((a, b) => Number(b.wet) - Number(a.wet))) {
  const l = layout[it.id];
  const others = items.filter((o) => o !== it);
  const around = others.flatMap((o) => written(o, layout[o.id]));
  const solid = [...others.map((o) => unitBox(layout[o.id].spot)), ...items.filter((o) => layout[o.id].center).map((o) => centerBox(layout[o.id].center, o.home))];
  for (const part of ["name", "rest"]) {
    const box = (dx, dy) => nameBox({ lines: l.lines, at: [l[part][0] + dx, l[part][1] + dy] }, it.wet);
    if (!around.some((b) => tooClose(box(0, 0), b))) continue;
    const steps = [];
    for (let dx = -14; dx <= 14; dx++) for (let dy = -10; dy <= 10; dy++) steps.push([dx, dy]);
    const clear = (b) => !around.some((o) => tooClose(b, o)) && ![...solid, ...(part === "name" ? [unitBox(l.spot)] : [])].some((o) => overlap(b, o));
    const step = steps.sort((a, b) => Math.hypot(...a) - Math.hypot(...b)).find(([dx, dy]) => clear(box(dx, dy)));
    if (step) l[part] = [l[part][0] + step[0], l[part][1] + step[1]];
    else console.log("reads as one with its neighbor:", it.id, part);
  }
}

// ---- compare what touches on the drawing with the rules ----
const touch = {};
for (const l of lines) {
  const [a, b] = l.sides.map((r) => names[r]);
  if (a && b) touch[[a, b].sort().join(" ")] = (touch[[a, b].sort().join(" ")] ?? 0) + l.length;
}
const type = (id) => map.provinces[id]?.type;
const edges = new Set([...map.edges.army, ...map.edges.fleet].map((e) => [...e].sort().join(" ")));
const seam = new Set([...edges].filter((e) => { const [a, b] = e.split(" "); return type(a) === "sea" || type(b) === "sea" || map.edges.army.some((x) => x.includes(a) && x.includes(b)); }));
const apart = [...seam].filter((e) => !((touch[e] ?? 0) >= 4));
const closed = Object.keys(touch).filter((e) => { const [a, b] = e.split(" "); return touch[e] >= 6 && type(a) && type(b) && !edges.has(e) && !([type(a), type(b)].includes("sea") && [type(a), type(b)].includes("land")); });
console.log("linked but not touching (drawn as dashed lines):", apart.join(", ") || "none");
// Where ships can pass along the coast and armies cannot, the border is just as thick.
const barred = Object.keys(touch).filter((e) => { const [a, b] = e.split(" "); return touch[e] >= 6 && [a, b].every((p) => type(p) && type(p) !== "sea") && edges.has(e) && !map.edges.army.some((x) => x.includes(a) && x.includes(b)); });
console.log("closed to armies only:", barred.join(", ") || "none");
console.log("touching but not linked (drawn as closed borders):", closed.map((e) => `${e}:${touch[e]}`).join(", ") || "none");
const boxes = items.flatMap((it) => {
  const l = layout[it.id];
  return [[it.id, "unit", unitBox(l.spot)], [it.id, "name", nameBox({ lines: l.lines, at: l.name }, it.wet)], ...(l.center ? [[it.id, "center", centerBox(l.center, it.home)]] : [])];
});
items.filter((it) => !it.cells.length).forEach((it) => console.log("no room at all:", it.id));
console.log("covering each other:", boxes.flatMap((a, i) => boxes.slice(i + 1).filter((b) => overlap(a[2], b[2])).map((b) => `${a[0]} ${a[1]} and ${b[0]} ${b[1]}`)).join(", ") || "none");
console.log("written as a code:", items.filter((it) => layout[it.id].lines[0] === it.code).map((it) => it.code).join(" ") || "none");

// Where two linked regions come closest, so the dashed line is as short as it can be.
const crossing = (e) => {
  const [a, b] = e.split(" ").map((id) => lines.filter((l) => l.sides.includes(names.indexOf(id))).flatMap((l) => l.pts));
  let best = [Infinity];
  for (const p of a) for (const q of b) { const d = Math.hypot(p[0] - q[0], p[1] - q[1]); if (d < best[0]) best = [d, p, q]; }
  return best.slice(1).map((p) => p.map(Math.round));
};
// A center written in the water needs a line to its land.
const leader = (id) => {
  const c = layout[id].center;
  if (!c || names[at(...c.map(Math.round))] === id) return {};
  const pts = lines.filter((l) => l.sides.includes(names.indexOf(id))).flatMap((l) => l.pts);
  const near = pts.reduce((a, b) => (Math.hypot(a[0] - c[0], a[1] - c[1]) <= Math.hypot(b[0] - c[0], b[1] - c[1]) ? a : b));
  return { leader: near.map(Math.round) };
};
const shapes = {
  width: W, height: H,
  provinces: Object.fromEntries(Object.keys(map.provinces).map((id) => [id, { path: outline(names.indexOf(id)), ...layout[id], ...leader(id) }])),
  scenery: { land: outline(names.indexOf(".land")), sea: outline(names.indexOf(".sea")) },
  closed: lines.filter((l) => [...closed, ...barred].includes(l.sides.map((r) => names[r]).sort().join(" "))).map((l) => start(l.pts) + text(l.pts)).join(""),
  links: apart.map(crossing),
};
writeFileSync(new URL("../web/resources/js/map-shapes.json", import.meta.url), JSON.stringify(shapes));
