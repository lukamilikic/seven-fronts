// Checks the resolver against a second, independent reading of docs/rules.md: sections 5 to 7 for orders, and 8 to 11.1 for the rest of the year.
// For orders it tries every combination of successful moves and keeps the consistent ones, which is slow but simple.
// Of seven positions, five are orders on a part of the map, one is retreats and one is builds, both on the whole map.
//   node tools/fuzz-resolver.mjs gen COUNT SEED > cases.jsonl
//   (run the resolver once per line, one output line each, into results.jsonl)
//   node tools/fuzz-resolver.mjs check cases.jsonl results.jsonl
//   node tools/fuzz-resolver.mjs second cases.jsonl > results.jsonl     (the answers of tools/resolver.mjs, to be checked in the same way)
//   node tools/fuzz-resolver.mjs same cases.jsonl results.jsonl      (whether tools/resolver.mjs gives the very same documents)
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import * as second from "./resolver.mjs";

const REGION = "LON SCO NOR DEN HAM LOW PAR BER RHI BAV SWE AQU NTH CHN BLS NWS NEA".split(" ");
const full = JSON.parse(readFileSync(new URL("../data/map.json", import.meta.url)));
const inside = (e) => REGION.includes(e[0]) && REGION.includes(e[1]);
const map = {
  centersToWin: 18,
  powers: Object.fromEntries(["DE", "GB", "FR", "SU"].map((p) => [p, { home: [] }])),
  provinces: Object.fromEntries(REGION.map((r) => [r, full.provinces[r]])),
  edges: { army: full.edges.army.filter(inside), fleet: full.edges.fleet.filter(inside) },
};
const linked = (kind, a, b) => map.edges[kind].some(([x, y]) => (x === a && y === b) || (x === b && y === a));
const type = (p) => map.provinces[p].type;

// ---- retreats and builds, on the whole map ----
const POWERS = Object.keys(full.powers);
const EVERYWHERE = Object.keys(full.provinces);
const CENTERS = EVERYWHERE.filter((p) => full.provinces[p].center);
const reach = (kind, from) => EVERYWHERE.filter((p) => full.edges[kind].some((e) => e.includes(from) && e.includes(p) && p !== from));
const fits = (kind, p) => (kind === "army" ? full.provinces[p].type !== "sea" : full.provinces[p].type !== "land");

/** Units and owners at random. Whoever has many units gets few centers and the other way round, so that builds and disbands both happen. */
function board(rnd, pick, phase) {
  const free = [...EVERYWHERE];
  const put = () => {
    const at = free.splice(rnd(free.length), 1)[0];
    const type = pick(["army", "fleet"].filter((k) => fits(k, at)));
    return { power: pick(POWERS), type, at };
  };
  const units = Array.from({ length: 8 + rnd(26) }, put);
  const greedy = rnd(6) ? null : pick(POWERS); // now and then somebody is about to win
  const centers = {};
  for (const c of CENTERS) if (rnd(5)) centers[c] = greedy && rnd(4) ? greedy : rnd(3) ? (POWERS.find((p) => full.powers[p].home.includes(c)) ?? pick(POWERS)) : pick(POWERS);
  if (phase === "builds") for (const u of units) if (full.provinces[u.at].center) centers[u.at] = u.power; // 9.1 has just been applied
  return { year: 1939 + rnd(9), season: phase === "builds" || rnd(2) ? "autumn" : "spring", phase, units, centers };
}
function retreatCase(rnd, pick) {
  const state = board(rnd, pick, "retreats");
  state.dislodged = [];
  // An army on an island has no neighbor by land. What beat it came by convoy.
  const beside = (u) => { const near = reach(u.type, u.at); return near.length ? near : EVERYWHERE; };
  // Whoever beat them stands where they stood.
  for (const u of state.units) {
    if (state.dislodged.length > 5 || rnd(3)) continue;
    const type = pick(["army", "fleet"].filter((k) => fits(k, u.at)));
    state.dislodged.push({ power: pick(POWERS.filter((p) => p !== u.power)), type, at: u.at, attackedFrom: pick(beside(u)), options: [] });
  }
  if (!state.dislodged.length) return retreatCase(rnd, pick);
  const empty = EVERYWHERE.filter((p) => !state.units.some((u) => u.at === p));
  state.contested = empty.filter(() => !rnd(6));
  const orders = [];
  for (const d of state.dislodged) {
    if (!rnd(8)) continue;
    const near = beside(d);
    const rivals = orders.map((o) => o.to).filter((to) => near.includes(to));
    const to = rnd(9) ? pick(rivals.length && rnd(2) ? rivals : near) : pick(EVERYWHERE);
    orders.push({ power: rnd(12) ? d.power : pick(POWERS), at: d.at, ...(rnd(7) ? { action: "retreat", to } : { action: "disband" }) });
    if (!rnd(9)) orders.push({ power: d.power, at: d.at, action: "retreat", to: pick(near) });
  }
  return { state, orders };
}
function buildCase(rnd, pick) {
  const state = board(rnd, pick, "builds");
  const orders = [];
  for (const power of POWERS) {
    const own = state.units.filter((u) => u.power === power);
    for (let n = rnd(5); n > 0; n--) {
      const build = own.length < Object.values(state.centers).filter((p) => p === power).length ? rnd(9) > 0 : rnd(9) === 0;
      if (build) orders.push({ power, at: rnd(8) ? pick(full.powers[power].home) : pick(CENTERS), action: "build", unit: pick(["army", "fleet"]) });
      else if (state.units.length) orders.push({ power, at: pick(own.length && rnd(8) ? own : state.units).at, action: "disband" });
    }
  }
  return { state, orders };
}

/** Section 8. What becomes of each order, and the units that are left. */
function retreat({ state, orders }) {
  const first = state.dislodged.map((d) => orders.find((o) => o.at === d.at && o.power === d.power));
  const goal = state.dislodged.map((d, i) => {
    const to = first[i]?.action === "retreat" ? first[i].to : null;
    const legal = to && reach(d.type, d.at).includes(to) && to !== d.attackedFrom && !state.contested.includes(to) && !state.units.some((u) => u.at === to);
    return legal ? to : null;
  });
  const safe = goal.map((to) => to && goal.filter((g) => g === to).length === 1);
  return {
    units: [...state.units, ...state.dislodged.flatMap(({ power, type }, i) => (safe[i] ? [{ power, type, at: goal[i] }] : []))],
    outcomes: [
      ...state.dislodged.map((d, i) => `${d.power} ${d.at} ${safe[i] ? "retreated" : "disbanded"}`),
      ...orders.filter((o) => !first.includes(o)).map((o) => `${o.power} ${o.at} invalid`),
    ],
  };
}
/** 10.4: how far each province is from the homes of a power, along the edges of one type. */
function distances(kind, power) {
  const far = Object.fromEntries(EVERYWHERE.map((p) => [p, full.powers[power].home.includes(p) ? 0 : Infinity]));
  for (let again = true; again; ) {
    again = false;
    for (const [a, b] of full.edges[kind]) for (const [x, y] of [[a, b], [b, a]]) if (far[x] + 1 < far[y]) [far[y], again] = [far[x] + 1, true];
  }
  return far;
}
const owns = (centers, power) => Object.values(centers).filter((p) => p === power).length;
const homes = (centers, units, power) => full.powers[power].home.filter((h) => centers[h] === power && !units.some((u) => u.at === h));
/** Section 10. */
function build({ state: { units, centers }, orders }) {
  const outcomes = [];
  for (const power of POWERS) {
    let short = owns(centers, power) - units.filter((u) => u.power === power).length;
    for (const o of orders.filter((x) => x.power === power)) {
      if (o.action === "build" && short > 0 && homes(centers, units, power).includes(o.at) && fits(o.unit, o.at)) {
        units = [...units, { power, type: o.unit, at: o.at }];
        outcomes.push(`${power} ${o.at} built`);
        short--;
      } else if (o.action === "disband" && short < 0 && units.some((u) => u.power === power && u.at === o.at)) {
        units = units.filter((u) => u.at !== o.at);
        outcomes.push(`${power} ${o.at} disbanded`);
        short++;
      } else outcomes.push(`${power} ${o.at} invalid`);
    }
    const far = { army: distances("army", power), fleet: distances("fleet", power) };
    const queue = units.filter((u) => u.power === power).sort((a, b) => {
      const [x, y] = [far[a.type][a.at], far[b.type][b.at]];
      return x !== y ? (x > y ? -1 : 1) : a.type !== b.type ? (a.type === "fleet" ? -1 : 1) : a.at < b.at ? -1 : 1;
    });
    for (const u of queue.slice(0, Math.max(0, -short))) {
      units = units.filter((x) => x !== u);
      outcomes.push(`${power} ${u.at} disbanded`);
    }
  }
  return { units, outcomes };
}
/** Sections 3, 9 and 11.1: who owns what now, and which phase is next. */
function after({ year, season, phase, centers }, units) {
  if (phase === "retreats" && season === "spring") return { year, season: "autumn", phase: "orders", centers };
  if (phase === "retreats") {
    centers = { ...centers, ...Object.fromEntries(units.filter((u) => full.provinces[u.at].center).map((u) => [u.at, u.power])) };
    const winner = POWERS.find((p) => owns(centers, p) >= full.centersToWin);
    if (winner) return { year, season, phase: "finished", centers, winner };
    const decides = (p) => { const short = owns(centers, p) - units.filter((u) => u.power === p).length; return short < 0 || (short > 0 && homes(centers, units, p).length > 0); };
    if (POWERS.some(decides)) return { year, season, phase: "builds", centers };
  }
  return { year: year + 1, season: "spring", phase: "orders", centers };
}
const sorted = (o) => Object.entries(o).sort(([a], [b]) => (a < b ? -1 : 1));
function checkRest(input, output, say, seen) {
  const { units, outcomes } = input.state.phase === "retreats" ? retreat(input) : build(input);
  const { centers, winner, ...next } = after(input.state, units);
  const place = (list) => list.map((u) => `${u.at} ${u.power} ${u.type}`).sort();
  assert.deepEqual(place(output.state.units), place(units), say("units"));
  assert.deepEqual(output.results.map((r) => `${r.order.power} ${r.order.at} ${r.outcome}`).sort(), outcomes.sort(), say("outcomes"));
  assert.deepEqual(sorted(output.state.centers), sorted(centers), say("owners"));
  assert.deepEqual([output.state.year, output.state.season, output.state.phase, output.state.winner ?? null], [next.year, next.season, next.phase, winner ?? null], say("what comes next"));
  seen[input.state.phase]++;
  if (winner) seen.won++;
}

function generate(count, seed) {
  let s = seed >>> 0;
  const rnd = (n) => {
    s = (s + 0x6d2b79f5) >>> 0;
    let t = Math.imul(s ^ (s >>> 15), 1 | s);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) % n;
  };
  const pick = (a) => a[rnd(a.length)];
  for (let c = 0; c < count; c++) {
    if (c % 7 > 4) {
      console.log(JSON.stringify({ map: full, ...(c % 7 === 5 ? retreatCase : buildCase)(rnd, pick) }));
      continue;
    }
    const free = [...REGION];
    const units = [];
    // Every other case is a fight over convoys in the North Sea and the Channel, where paradoxes live.
    const focus = c % 2 ? ["NTH", "CHN"] : [];
    const coasts = REGION.filter((r) => type(r) === "coast" && focus.some((f) => linked("fleet", f, r)));
    for (let i = focus.length ? 7 + rnd(4) : 5 + rnd(6); i > 0; i--) {
      const wish = focus[units.length] ?? (focus.length && rnd(4) ? pick(coasts) : pick(free));
      if (!free.includes(wish)) continue;
      const at = free.splice(free.indexOf(wish), 1)[0];
      const kind = type(at) === "sea" ? "fleet" : type(at) === "land" ? "army" : pick(["army", "fleet"]);
      units.push({ power: pick(Object.keys(map.powers)), type: kind, at });
    }
    const orders = units.map((u) => ({ power: u.power, at: u.at, action: "hold" }));
    const near = (u) => REGION.filter((r) => linked(u.type, u.at, r));
    units.forEach((u, i) => {
      if (focus.includes(u.at) || (type(u.at) === "sea" ? rnd(3) : rnd(5) > 2)) return;
      const convoy = u.type === "army" && type(u.at) === "coast" && rnd(2) === 0;
      const attack = focus.filter((f) => near(u).includes(f));
      const held = units.map((x) => x.at).filter((p) => coasts.includes(p) && p !== u.at);
      const to = pick(
        convoy ? (focus.length && held.length ? held : REGION.filter((r) => type(r) === "coast" && r !== u.at))
          : attack.length ? attack : near(u));
      Object.assign(orders[i], { action: "move", to, convoy });
    });
    const convoyed = orders.filter((o) => o.convoy);
    units.forEach((u, i) => {
      if (orders[i].action !== "hold") return;
      if (type(u.at) === "sea" && convoyed.length && rnd(3)) {
        const o = pick(convoyed);
        return Object.assign(orders[i], { action: "convoy", from: o.at, to: o.to });
      }
      const able = orders.filter((o, j) => j !== i && linked(u.type, u.at, o.action === "move" ? o.to : o.at));
      if (!able.length || !rnd(6)) return;
      const vital = able.filter((o) => focus.includes(o.action === "move" ? o.to : o.at));
      const o = pick(vital.length ? vital : able);
      Object.assign(orders[i], { action: "support", from: o.at }, o.action === "move" ? { to: o.to } : {});
    });
    const state = { year: 1939, season: "spring", phase: "orders", units, centers: {} };
    console.log(JSON.stringify({ map, state, orders }));
  }
}

/** All consistent results when the convoys in `failed` are forced to fail. */
function solve({ state: { units }, orders }, failed) {
  const n = units.length;
  const at = units.map((u) => u.at);
  const who = (p) => at.indexOf(p);
  const goes = (i) => orders[i].action === "move";
  const movers = at.map((_, i) => i).filter(goes);
  const duel = (a, b) => goes(a) && goes(b) && orders[a].to === at[b] && orders[b].to === at[a] && !orders[a].convoy && !orders[b].convoy;
  const helps = (h, i) => orders[h].action === "support" && orders[h].from === at[i] && (goes(i) ? orders[h].to === orders[i].to : orders[h].to === undefined);
  const found = [];
  for (let mask = 0; mask < 1 << movers.length; mask++) {
    const won = new Set(movers.filter((_, k) => (mask >> k) & 1));
    const lost = at.map((p, i) => !won.has(i) && movers.some((m) => won.has(m) && orders[m].to === p)); // dislodged
    const arrives = (i) => {
      if (!orders[i].convoy) return true;
      if (failed.has(i)) return false;
      const ships = at.map((_, h) => h).filter((h) => orders[h].action === "convoy" && orders[h].from === at[i] && orders[h].to === orders[i].to && !lost[h]);
      const seen = new Set(ships.filter((h) => linked("fleet", at[i], at[h])));
      for (const h of seen) for (const k of ships) if (linked("fleet", at[h], at[k])) seen.add(k);
      return [...seen].some((h) => linked("fleet", at[h], orders[i].to));
    };
    const there = movers.map(arrives);
    const lands = (i) => there[movers.indexOf(i)];
    const isCut = (h) => lost[h] || movers.some((m) => orders[m].to === at[h] && lands(m) && units[m].power !== units[h].power && at[m] !== (orders[h].to ?? orders[h].from));
    const power = (i, without) => 1 + at.filter((_, h) => h !== i && helps(h, i) && !isCut(h) && units[h].power !== without).length;
    const wins = (i) => {
      if (!lands(i)) return false;
      const o = who(orders[i].to);
      for (const r of movers) {
        if (r === i || orders[r].to !== orders[i].to || !lands(r)) continue;
        if (o >= 0 && duel(r, o) && won.has(o)) continue;
        if (power(i) <= power(r)) return false;
      }
      if (o < 0 || (won.has(o) && !duel(i, o))) return true;
      if (units[o].power === units[i].power) return false;
      const defense = goes(o) && !duel(i, o) ? 1 : power(o);
      return power(i, units[o].power) > defense;
    };
    if (movers.every((i) => wins(i) === won.has(i)))
      found.push({
        won, lost,
        cut: at.map((_, h) => orders[h].action === "support" && isCut(h)),
        lands: there.join(),
        contested: REGION.filter((p) => {
          const o = who(p);
          if (movers.some((m) => won.has(m) && orders[m].to === p) || (o >= 0 && !won.has(o))) return false;
          return movers.some((m) => orders[m].to === p && lands(m) && !(o >= 0 && duel(m, o)));
        }),
      });
  }
  return found;
}
const settled = (found) => found.length > 0 && found.every((f) => f.lands === found[0].lands);

function check(casesFile, resultsFile) {
  const lines = (f) => readFileSync(f, "utf8").trim().split("\n");
  const cases = lines(casesFile);
  const results = lines(resultsFile);
  assert.equal(cases.length, results.length, "one result per case");
  const seen = { plain: 0, ring: 0, paradox: 0, convoyed: 0, dislodged: 0, cut: 0, retreats: 0, builds: 0, won: 0 };
  cases.forEach((line, c) => {
    const input = JSON.parse(line);
    const got = JSON.parse(results[c]).results;
    const say = (what) => `case ${c}: ${what}\n${line.slice(line.indexOf('"state"'))}\n${results[c]}`;
    if (input.state.phase !== "orders") return checkRest(input, JSON.parse(results[c]), say, seen);
    const paradox = new Set(got.flatMap((r, i) => (r.outcome === "convoy_paradox" ? [i] : [])));
    // No smaller set of failed convoys may already give one answer.
    for (const drop of [new Set(), ...[...paradox].map((x) => new Set([...paradox].filter((y) => y !== x)))])
      if (drop.size < paradox.size) assert(!settled(solve(input, drop)), say("a convoy was failed without need"));
    const found = solve(input, paradox);
    assert(settled(found), say("no single consistent result"));
    const want = found.reduce((a, b) => (b.won.size > a.won.size ? b : a));
    got.forEach((r, i) => {
      assert.equal(r.outcome === "moved", want.won.has(i), say(`move of ${r.order.at}`));
      assert.equal(!!r.dislodged, want.lost[i], say(`dislodgement in ${r.order.at}`));
      const matched = r.outcome === "supported" || r.outcome === "support_cut";
      if (matched) assert.equal(r.outcome === "support_cut", want.cut[i], say(`support from ${r.order.at}`));
    });
    const out = JSON.parse(results[c]).state;
    if (out.phase === "retreats") {
      assert.deepEqual([...out.contested].sort(), [...want.contested].sort(), say("standoffs"));
      for (const d of out.dislodged) {
        const open = REGION.filter((p) => linked(d.type, d.at, p) && p !== d.attackedFrom && !out.contested.includes(p) && !out.units.some((u) => u.at === p));
        assert.deepEqual([...d.options].sort(), open.sort(), say(`retreats from ${d.at}`));
      }
    }
    seen[paradox.size ? "paradox" : found.length > 1 ? "ring" : "plain"]++;
    if (got.some((r) => r.outcome === "moved" && r.order.convoy)) seen.convoyed++;
    if (got.some((r) => r.dislodged)) seen.dislodged++;
    if (got.some((r) => r.outcome === "support_cut")) seen.cut++;
  });
  console.log(`${cases.length} positions agree:`, JSON.stringify(seen));
}

/** The other resolver has to say the same about everything: outcomes, the new board, the options for retreats. */
function same(casesFile, resultsFile) {
  const lines = (f) => readFileSync(f, "utf8").trim().split("\n");
  // Fields in one sequence. Leaving a field out, null and false all mean "no".
  const plain = (x) => JSON.stringify(x, (_, v) => (v && typeof v === "object" && !Array.isArray(v) ? Object.fromEntries(Object.entries(v).filter(([, y]) => y !== null && y !== false && y !== "").sort(([p], [q]) => (p < q ? -1 : 1))) : v));
  const [cases, results] = [lines(casesFile), lines(resultsFile)];
  assert.equal(cases.length, results.length, "one result per case");
  cases.forEach((line, c) => {
    const { map: on, state, orders } = JSON.parse(line);
    assert.equal(plain(second.resolve(second.board(on), state, orders)), plain(JSON.parse(results[c])), `case ${c}: the two resolvers differ\n${line.slice(line.indexOf('"state"'))}`);
  });
  console.log(`both resolvers give the same ${cases.length} documents`);
}

const [mode, a, b] = process.argv.slice(2);
if (mode === "gen") generate(Number(a), Number(b));
else if (mode === "same") same(a, b);
else if (mode === "second")
  for (const line of readFileSync(a, "utf8").trim().split("\n")) {
    const { map: on, state, orders } = JSON.parse(line);
    console.log(JSON.stringify(second.resolve(second.board(on), state, orders)));
  }
else check(a, b);
