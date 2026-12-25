// Checks the resolver against a second, independent reading of docs/rules.md sections 5 to 7.
// It tries every combination of successful moves and keeps the consistent ones, which is slow but simple.
//   node tools/fuzz-resolver.mjs gen COUNT SEED > cases.jsonl
//   (run the resolver once per line, one output line each, into results.jsonl)
//   node tools/fuzz-resolver.mjs check cases.jsonl results.jsonl
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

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
  const seen = { plain: 0, ring: 0, paradox: 0, convoyed: 0, dislodged: 0, cut: 0 };
  cases.forEach((line, c) => {
    const input = JSON.parse(line);
    const got = JSON.parse(results[c]).results;
    const say = (what) => `case ${c}: ${what}\n${line.slice(line.indexOf('"state"'))}\n${results[c]}`;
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
    if (out.phase === "retreats") assert.deepEqual([...out.contested].sort(), [...want.contested].sort(), say("standoffs"));
    seen[paradox.size ? "paradox" : found.length > 1 ? "ring" : "plain"]++;
    if (got.some((r) => r.outcome === "moved" && r.order.convoy)) seen.convoyed++;
    if (got.some((r) => r.dislodged)) seen.dislodged++;
    if (got.some((r) => r.outcome === "support_cut")) seen.cut++;
  });
  console.log(`${cases.length} positions agree:`, JSON.stringify(seen));
}

const [mode, a, b] = process.argv.slice(2);
if (mode === "gen") generate(Number(a), Number(b));
else check(a, b);
