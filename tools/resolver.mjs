#!/usr/bin/env node
// The resolver a second time, in JavaScript: the same document in, the same document out. See resolver/README.md.
// The site runs the one in Blood. This one is there so that nobody depends on a compiler they cannot get:
// GitHub checks on every push that both give the same answers, and RESOLVER_PATH can put this one in its place.
import { readFileSync, realpathSync } from "node:fs";
import { fileURLToPath } from "node:url";

class Refused extends Error {}
const refuse = (why) => { throw new Refused(why); };
const KINDS = ["army", "fleet"];
const PHASES = ["orders", "retreats", "builds", "finished"];

/** The map as lists of neighbors, in the order the edges are written down. */
export function board(map) {
  const { provinces, powers, edges } = map;
  const next = {};
  const stands = (kind, id) => provinces[id].type !== (kind === "army" ? "sea" : "land");
  for (const kind of KINDS) {
    next[kind] = Object.fromEntries(Object.keys(provinces).map((id) => [id, []]));
    for (const [a, b] of edges[kind]) {
      for (const id of [a, b]) if (!provinces[id]) refuse(`unknown province: ${id}`);
      if (!stands(kind, a) || !stands(kind, b)) refuse(`edge does not fit the terrain: ${a}-${b}`);
      next[kind][a].push(b);
      next[kind][b].push(a);
    }
  }
  return { provinces, powers, next, stands, names: Object.keys(powers), toWin: map.centersToWin };
}

/** Refuses a state that no game can produce. */
function checkState(b, s) {
  const known = (id) => b.provinces[id] ?? refuse(`unknown province: ${id}`);
  const power = (id) => b.powers[id] ?? refuse(`unknown power: ${id}`);
  if (!PHASES.includes(s.phase)) refuse(`unknown phase: ${s.phase}`);
  const used = new Set();
  for (const u of [...s.units, ...s.dislodged]) {
    known(u.at);
    power(u.power);
    if (!KINDS.includes(u.type) || !b.stands(u.type, u.at)) refuse(`unit cannot stand in ${u.at}`);
  }
  for (const u of s.units) {
    if (used.has(u.at)) refuse(`two units in ${u.at}`);
    used.add(u.at);
  }
  for (const d of s.dislodged) known(d.attackedFrom);
  s.contested.forEach(known);
  for (const [id, owner] of Object.entries(s.centers)) {
    if (!known(id).center) refuse(`not a center: ${id}`);
    power(owner);
  }
  if (s.phase === "finished") refuse("the game is finished");
}

// ---- orders (sections 4 to 7) ----

/** What an order comes to, or null if the unit cannot do that (4.3, 4.5, 7.1, 7.2). */
function legal(b, at, unit, o) {
  const { provinces, next } = b;
  const { at: here, type: kind } = unit;
  const near = next[kind][here];
  if (o.action === "hold") return { does: "hold" };
  if (o.action === "move") {
    if (!provinces[o.to]) return null;
    const ok = o.convoy ? kind === "army" && o.to !== here && provinces[here].type === "coast" && provinces[o.to].type === "coast" : near.includes(o.to);
    return ok ? { does: "move", to: o.to, convoy: !!o.convoy } : null;
  }
  if (o.action === "support") {
    if (!o.from || o.from === here || !at.has(o.from)) return null;
    if (o.to == null) return near.includes(o.from) ? { does: "support", from: o.from } : null;
    return o.to !== o.from && near.includes(o.to) ? { does: "support", from: o.from, to: o.to } : null;
  }
  if (o.action === "convoy") {
    const army = at.get(o.from)?.type === "army";
    return army && provinces[o.to] && kind === "fleet" && provinces[here].type === "sea" ? { does: "convoy", from: o.from, to: o.to } : null;
  }
  return null;
}

/** Whether `h` is ordered to support or carry exactly what `u` was ordered to do (4.6, 7.1). */
const matches = (h, u) => {
  if (h.from !== u.at) return false;
  if (h.does === "support") return h.to === undefined ? u.does !== "move" : u.does === "move" && u.to === h.to;
  return h.does === "convoy" && u.does === "move" && u.convoy && u.to === h.to;
};
/** Two units ordered into each other's provinces, neither by convoy (5.5). */
const duel = (a, b) => a.does === "move" && b.does === "move" && a.to === b.at && b.to === a.at && !a.convoy && !b.convoy;

/**
 * Three questions per unit: does its move have a route, does it get in, is its support cut. Each answer is true, false, or
 * undefined while it is open. What is certain is filled in until nothing changes. What is left is a ring or a paradox.
 */
function adjudicate(pieces, sea) {
  const at = new Map(pieces.map((p) => [p.at, p]));
  const into = new Map();
  for (const p of pieces) if (p.does === "move") into.set(p.to, [...(into.get(p.to) ?? []), p]);
  const entering = (id) => into.get(id) ?? [];
  const helpers = new Map(pieces.map((p) => [p, pieces.filter((h) => h !== p && matches(h, p))]));
  const cell = (p, what) => pieces.indexOf(p) * 3 + what;
  const [ROUTE, WIN, CUT] = [0, 1, 2];

  /** Certain and possible strength, leaving out supports given by `skip` (5.1, 5.9). */
  const strength = (known, p, skip) => {
    let lo = 1, hi = 1;
    for (const h of helpers.get(p)) {
      if (h.does !== "support" || h.power === skip) continue;
      const cut = known[cell(h, CUT)];
      if (cut !== true) hi++;
      if (cut === false) lo++;
    }
    return [lo, hi];
  };
  const beats = ([lo, hi], [low, high]) => (lo > high ? true : hi <= low ? false : undefined);
  const all = (...answers) => (answers.includes(false) ? false : answers.includes(undefined) ? undefined : true);
  const any = (answers) => (answers.includes(true) ? true : answers.includes(undefined) ? undefined : false);
  const sunk = (known, p) => any(entering(p.at).map((a) => known[cell(a, WIN)]));
  const chained = (known, p, hopeful) => {
    const left = helpers.get(p).filter((h) => h.does === "convoy").filter((h) => { const s = sunk(known, h); return s === false || (hopeful && s === undefined); }).map((h) => h.at);
    const seen = [p.at];
    for (const here of seen) {
      if (here !== p.at && sea[here].includes(p.to)) return true;
      for (const id of left) if (sea[here].includes(id) && !seen.includes(id)) seen.push(id);
    }
    return false;
  };
  const answer = {
    [ROUTE]: (known, p) => (p.does !== "move" ? false : !p.convoy || chained(known, p, false) ? true : chained(known, p, true) ? undefined : false),
    [WIN]: (known, p) => {
      if (p.does !== "move") return false;
      const o = at.get(p.to);
      const entry = () => { // 5.2, 5.5, 5.9
        if (!o) return true;
        const own = o.power === p.power;
        const mine = strength(known, p, o.power);
        if (o.does !== "move" || duel(p, o)) return own ? false : beats(mine, strength(known, o));
        const stays = own ? false : beats(mine, [1, 1]);
        const leaves = known[cell(o, WIN)];
        return leaves === true ? true : leaves === false ? stays : stays || undefined;
      };
      const rivals = () => { // 5.3, 5.4, 5.6, 7.4
        const mine = strength(known, p);
        return all(true, ...entering(p.to).map((r) => {
          const comes = known[cell(r, ROUTE)];
          if (r === p || comes === false) return true;
          const theirs = strength(known, r);
          if (comes === undefined) theirs[0] = 0;
          if (o && duel(r, o)) {
            const lost = known[cell(o, WIN)];
            if (lost) return true;
            if (lost === undefined) theirs[0] = 0;
          }
          return beats(mine, theirs);
        }));
      };
      return all(known[cell(p, ROUTE)], entry(), rivals());
    },
    [CUT]: (known, p) => { // section 6
      if (p.does !== "support") return false;
      const attackers = entering(p.at).filter((a) => a.power !== p.power && a.at !== (p.to ?? p.from));
      return any([sunk(known, p), ...attackers.map((a) => known[cell(a, ROUTE)])]);
    },
  };
  const work = (known, d) => answer[d % 3](known, pieces[Math.floor(d / 3)]);
  const settle = (known) => {
    for (let changed = true; changed; ) {
      changed = false;
      for (let d = 0; d < known.length; d++) if (known[d] === undefined && (known[d] = work(known, d)) !== undefined) changed = true;
    }
    return known;
  };
  /** The open answers that `d` depends on, directly. */
  const reads = (known, d) => {
    const p = pieces[Math.floor(d / 3)];
    const cuts = (u) => helpers.get(u).map((h) => cell(h, CUT));
    const out = [];
    if (d % 3 === ROUTE) for (const h of helpers.get(p)) out.push(...entering(h.at).map((a) => cell(a, WIN)));
    else if (d % 3 === CUT) for (const a of entering(p.at)) out.push(cell(a, ROUTE), cell(a, WIN));
    else if (p.does === "move") {
      out.push(...cuts(p));
      for (const r of entering(p.to)) out.push(cell(r, ROUTE), ...cuts(r));
      const o = at.get(p.to);
      if (o) out.push(cell(o, WIN), ...cuts(o));
    }
    return out.filter((x) => known[x] === undefined && x !== d);
  };
  const reach = (known, d) => {
    const seen = new Set(reads(known, d));
    for (const x of seen) for (const y of reads(known, x)) seen.add(y);
    return [...seen];
  };

  let known = settle(Array(pieces.length * 3).fill(undefined));
  const paradox = new Set();
  while (known.includes(undefined)) {
    // The smallest set belongs to a loop with nothing open outside it.
    let loop = null;
    for (let d = 0; d < known.length; d++) {
      if (known[d] !== undefined) continue;
      const r = reach(known, d);
      if (!loop || r.length < loop.length) loop = r;
    }
    const routes = loop.filter((d) => d % 3 === ROUTE);
    if (!routes.length) { // a ring: everyone moves if that is consistent (5.7)
      const d = loop.find((x) => x % 3 === WIN);
      const trial = [...known];
      trial[d] = true;
      settle(trial);
      known[d] = work(trial, d) === true;
    } else { // 7.5: the one consistent answer, or the convoys fail
      const fits = [];
      for (let mask = 0; mask < 1 << routes.length; mask++) {
        const trial = [...known];
        const guess = routes.map((_, k) => ((mask >> k) & 1) === 1);
        routes.forEach((d, k) => { trial[d] = guess[k]; });
        settle(trial);
        if (routes.every((d, k) => work(trial, d) === guess[k])) fits.push(guess);
      }
      routes.forEach((d, k) => {
        known[d] = fits.length === 1 && fits[0][k];
        if (fits.length !== 1) paradox.add(pieces[Math.floor(d / 3)]);
      });
    }
    known = settle(known);
  }
  return { routed: (p) => known[cell(p, ROUTE)], moved: (p) => known[cell(p, WIN)], cut: (p) => known[cell(p, CUT)], paradox };
}

/** The first order for each unit counts. The others are refused (4.2). */
function assign(units, orders, results) {
  const given = new Map();
  for (const o of orders) {
    const unit = units.find((u) => u.at === o.at && u.power === o.power);
    if (unit && !given.has(unit)) given.set(unit, o);
    else results.push({ order: o, outcome: "invalid" });
  }
  return given;
}

function runOrders(b, s, orders) {
  const results = [];
  const at = new Map(s.units.map((u) => [u.at, u]));
  const given = assign(s.units, orders, results);
  const bad = new Set();
  const pieces = s.units.map((u) => {
    const act = given.has(u) ? legal(b, at, u, given.get(u)) : { does: "hold" };
    const piece = { power: u.power, at: u.at, ...(act ?? { does: "hold" }) };
    if (!act) bad.add(piece);
    return piece;
  });
  const v = adjudicate(pieces, b.next.fleet);
  const matched = (p) => pieces.some((x) => matches(p, x));
  const outcome = (p) => {
    if (bad.has(p)) return "invalid";
    if (p.does === "hold") return "held";
    if (p.does === "move") return v.moved(p) ? "moved" : v.paradox.has(p) ? "convoy_paradox" : v.routed(p) ? "bounced" : "convoy_failed";
    if (!matched(p)) return "no_match";
    return p.does === "convoy" ? "convoyed" : v.cut(p) ? "support_cut" : "supported";
  };
  const units = [];
  pieces.forEach((p, i) => {
    const unit = s.units[i];
    const attacker = pieces.find((a) => v.moved(a) && a.to === p.at);
    const beaten = !v.moved(p) && !!attacker;
    results.push({ order: given.get(unit) ?? { power: p.power, at: p.at, action: "hold" }, outcome: outcome(p), dislodged: beaten });
    if (beaten) s.dislodged.push({ ...unit, attackedFrom: attacker.at, options: [] });
    else units.push({ ...unit, at: v.moved(p) ? p.to : p.at });
  });
  s.units = units;
  const taken = new Set(units.map((u) => u.at));
  // Empty provinces that somebody failed to enter. Whoever is beaten head-to-head has no effect there (5.4 to 5.6, 7.4).
  s.contested = [...new Set(pieces.filter((p) => p.does === "move" && !v.moved(p) && v.routed(p) && !taken.has(p.to) && !pieces.some((q) => v.moved(q) && duel(p, q))).map((p) => p.to))];
  for (const d of s.dislodged) d.options = retreats(b, s, d);
  return results;
}

// ---- retreats and builds (sections 8 and 10) ----

const retreats = (b, s, d) => b.next[d.type][d.at].filter((id) => id !== d.attackedFrom && !s.contested.includes(id) && !s.units.some((u) => u.at === id));

function runRetreats(b, s, orders) {
  const results = [];
  const given = assign(s.dislodged, orders, results);
  const goals = s.dislodged.map((d) => { const o = given.get(d); return o?.action === "retreat" && retreats(b, s, d).includes(o.to) ? o.to : null; });
  s.dislodged.forEach((d, i) => {
    const safe = goals[i] && goals.filter((g) => g === goals[i]).length === 1;
    if (safe) s.units.push({ power: d.power, type: d.type, at: goals[i] });
    results.push({ order: given.get(d) ?? { power: d.power, at: d.at, action: "disband" }, outcome: safe ? "retreated" : "disbanded" });
  });
  return results;
}

const owned = (s, power) => Object.values(s.centers).filter((p) => p === power).length;
const fielded = (s, power) => s.units.filter((u) => u.power === power).length;
const sites = (b, s, power) => b.powers[power].home.filter((id) => s.centers[id] === power && !s.units.some((u) => u.at === id));

/** Moves from a unit to its nearest home center on an empty board (10.4). */
function distance(b, u) {
  const steps = new Map([[u.at, 0]]);
  for (const [id, n] of steps) {
    if (b.powers[u.power].home.includes(id)) return n;
    for (const to of b.next[u.type][id]) if (!steps.has(to)) steps.set(to, n + 1);
  }
  return Infinity;
}

function runBuilds(b, s, orders) {
  const results = orders.map((o) => {
    const spare = b.powers[o.power] ? owned(s, o.power) - fielded(s, o.power) : 0;
    if (o.action === "build" && spare > 0 && KINDS.includes(o.unit) && b.provinces[o.at] && b.stands(o.unit, o.at) && sites(b, s, o.power).includes(o.at)) {
      s.units.push({ power: o.power, type: o.unit, at: o.at });
      return { order: o, outcome: "built" };
    }
    if (o.action === "disband" && spare < 0 && s.units.some((u) => u.power === o.power && u.at === o.at)) {
      s.units = s.units.filter((u) => u.at !== o.at);
      return { order: o, outcome: "disbanded" };
    }
    return { order: o, outcome: "invalid" };
  });
  for (const power of b.names) {
    const over = fielded(s, power) - owned(s, power);
    if (over <= 0) continue;
    // The farthest from home goes first, then a fleet before an army, then by the code of the province.
    const queue = s.units.filter((u) => u.power === power).map((u) => ({ ...u, far: distance(b, u) }))
      .sort((x, y) => (x.far !== y.far ? (x.far > y.far ? -1 : 1) : x.type !== y.type ? (x.type === "fleet" ? -1 : 1) : x.at < y.at ? -1 : 1));
    for (const { at } of queue.slice(0, over)) {
      s.units = s.units.filter((u) => u.at !== at);
      results.push({ order: { power, at, action: "disband" }, outcome: "disbanded" });
    }
  }
  return results;
}

/** On to the next phase in which somebody has a decision (3.2, 3.3). */
function advance(b, s) {
  if (s.phase === "orders" && s.dislodged.some((d) => d.options.length)) { s.phase = "retreats"; return; }
  s.dislodged = [];
  s.contested = [];
  if (s.phase !== "builds") {
    if (s.season === "spring") { s.season = "autumn"; s.phase = "orders"; return; }
    for (const u of s.units) if (b.provinces[u.at].center) s.centers[u.at] = u.power;
    const winner = b.names.find((p) => owned(s, p) >= b.toWin);
    if (winner) { s.winner = winner; s.phase = "finished"; return; }
    if (b.names.some((p) => { const spare = owned(s, p) - fielded(s, p); return spare < 0 || (spare > 0 && sites(b, s, p).length); })) { s.phase = "builds"; return; }
  }
  s.year++;
  s.season = "spring";
  s.phase = "orders";
}

/** Runs one phase. `b` is what `board` made of the map. */
export function resolve(b, state, orders) {
  const s = { ...state, units: state.units.map((u) => ({ ...u })), centers: { ...state.centers }, dislodged: state.dislodged ?? [], contested: state.contested ?? [] };
  checkState(b, s);
  if (s.phase === "orders") s.dislodged = [];
  const results = (s.phase === "orders" ? runOrders : s.phase === "retreats" ? runRetreats : runBuilds)(b, s, orders);
  advance(b, s);
  return { state: s, results };
}

if (process.argv[1] && realpathSync(process.argv[1]) === fileURLToPath(import.meta.url)) {
  try {
    const { map, state, orders } = JSON.parse(readFileSync(0, "utf8"));
    process.stdout.write(`${JSON.stringify(resolve(board(map), state, orders))}\n`);
  } catch (problem) {
    console.error(`resolver: ${problem instanceof Refused ? problem.message : `bad input: ${problem.message}`}`);
    process.exitCode = 2;
  }
}
