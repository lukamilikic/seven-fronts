// Checks data/map.json against the design rules and prints the balance table.
// Usage: node tools/check-map.mjs
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const map = JSON.parse(readFileSync(new URL("../data/map.json", import.meta.url)));
const { powers, provinces, edges } = map;
const ids = Object.keys(provinces);
const type = (id) => provinces[id].type;
const MOVES_IN_TWO_YEARS = 4; // spring + autumn, twice

// --- structure ---
const adj = { army: {}, fleet: {} };
for (const kind of ["army", "fleet"]) {
  for (const id of ids) adj[kind][id] = new Set();
  for (const [a, b] of edges[kind]) {
    assert(provinces[a] && provinces[b], `${kind} edge ${a}-${b}: unknown province`);
    assert(a !== b && !adj[kind][a].has(b), `${kind} edge ${a}-${b}: duplicate or self`);
    const banned = kind === "army" ? "sea" : "land";
    assert(type(a) !== banned && type(b) !== banned, `${kind} edge ${a}-${b}: wrong terrain`);
    adj[kind][a].add(b);
    adj[kind][b].add(a);
  }
}
const seasOf = (id) => [...adj.fleet[id]].filter((n) => type(n) === "sea");
for (const [a, b] of edges.fleet) {
  if (type(a) !== "coast" || type(b) !== "coast") continue;
  assert(seasOf(a).some((s) => adj.fleet[b].has(s)), `fleet edge ${a}-${b}: no shared sea`);
}
for (const id of ids) {
  assert(["land", "coast", "sea"].includes(type(id)), `${id}: bad type`);
  if (type(id) === "coast") assert(seasOf(id).length, `${id}: coast without a sea`);
  if (type(id) === "sea") assert(!provinces[id].center, `${id}: sea with a center`);
  assert(adj.army[id].size + adj.fleet[id].size >= 2, `${id}: dead end`);
}

// --- centers and units ---
const centers = ids.filter((id) => provinces[id].center);
const homeOwner = {};
for (const [p, { home, units }] of Object.entries(powers)) {
  assert(home.length >= 3 && home.length <= 4, `${p}: ${home.length} home centers`);
  for (const h of home) {
    assert(provinces[h]?.center && !homeOwner[h], `${p}: bad home center ${h}`);
    homeOwner[h] = p;
  }
  assert.deepEqual(units.map((u) => u[1]).sort(), [...home].sort(), `${p}: one unit per home center`);
  for (const [kind, at] of units) assert(type(at) !== (kind === "army" ? "sea" : "land"), `${p}: ${kind} in ${at}`);
}
const neutral = centers.filter((c) => !homeOwner[c]);
assert.equal(Object.keys(powers).length, 7);
assert.equal(centers.length, 34);
assert.equal(map.centersToWin, Math.floor(centers.length / 2) + 1);

// --- distances (empty board, no convoys) ---
function distances(kind, from) {
  const dist = { [from]: 0 };
  const queue = [from];
  for (const at of queue) for (const n of adj[kind][at]) if (!(n in dist)) (dist[n] = dist[at] + 1), queue.push(n);
  return dist;
}
assert.equal(Object.keys(distances("fleet", "NWA")).length, ids.filter((i) => type(i) !== "land").length, "fleet graph split");

const reach = {}; // power -> province -> fewest moves by any starting unit
for (const [p, { units }] of Object.entries(powers)) {
  reach[p] = {};
  for (const [kind, at] of units)
    for (const [id, d] of Object.entries(distances(kind, at))) reach[p][id] = Math.min(reach[p][id] ?? Infinity, d);
}

const threatens = (p) =>
  Object.keys(powers)
    .filter((q) => q !== p)
    .map((q) => [q, Math.min(...powers[q].home.map((h) => reach[p][h] ?? Infinity))])
    .filter(([, d]) => d <= MOVES_IN_TWO_YEARS)
    .sort((a, b) => a[1] - b[1]);

console.log(`${ids.length} provinces (${["land", "coast", "sea"].map((t) => `${ids.filter((i) => type(i) === t).length} ${t}`).join(", ")}), ${centers.length} centers, ${neutral.length} neutral\n`);
for (const p of Object.keys(powers)) {
  const threats = threatens(p);
  assert(threats.length >= 2, `${p} threatens only ${threats.length} powers in two years`);
  assert(threats[0][1] >= 2, `${p} starts next to a home center of ${threats[0][0]}`);
  const threatenedBy = Object.keys(powers).filter((q) => q !== p && threatens(q).some(([t]) => t === p));
  assert(threatenedBy.length >= 2, `${p} is isolated`);
  const near = (max) => neutral.filter((n) => reach[p][n] <= max).map((n) => `${n}:${reach[p][n]}`).sort((a, b) => a.slice(4) - b.slice(4));
  console.log(`${p}  threatens ${threats.map(([q, d]) => `${q}:${d}`).join(" ")}`);
  console.log(`    threatened by ${threatenedBy.join(" ")}`);
  console.log(`    neutral in year 1: ${near(2).join(" ")} | year 2: ${near(4).slice(near(2).length).join(" ")}`);
}
// Flat map: the US mainland and Japan are opposite ends, with no shortcut across the Pacific.
const endToEnd = distances("fleet", "NYC").TOK;
assert(endToEnd > MOVES_IN_TWO_YEARS, `New York is only ${endToEnd} moves from Tokyo`);
console.log(`\nNew York to Tokyo by fleet: ${endToEnd} moves`);

console.log("\nneutral centers, moves needed per power");
for (const n of neutral)
  console.log(`${n}  ${Object.keys(powers).filter((p) => reach[p][n] <= 4).sort((a, b) => reach[a][n] - reach[b][n]).map((p) => `${p}:${reach[p][n]}`).join(" ")}`);

// Two units of one power that can both border a home center after spring can attack it 2 to 1 in autumn.
console.log("\nhome centers one power can attack with two units in year 1 (no convoys)");
for (const [target, owner] of Object.entries(homeOwner))
  for (const [p, { units }] of Object.entries(powers)) {
    if (p === owner) continue;
    // Every province each unit can stand in after spring and still border the target.
    const staging = units.map(([kind, at]) => [...adj[kind][at]].filter((n) => adj[kind][target].has(n)));
    const pairs = units.flatMap((_, i) => units.slice(0, i).map((_, j) => [j, i])).flatMap(([i, j]) => staging[i].flatMap((a) => staging[j].filter((b) => b !== a).map((b) => `${units[i][1]}-${a} + ${units[j][1]}-${b}`)));
    if (pairs.length) console.log(`${target} (${owner}) by ${p}: ${pairs.join(", ")}`);
  }

// The rules write the setup out. It has to be the same one.
const rules = readFileSync(new URL("../docs/rules.md", import.meta.url), "utf8");
const names = (list) => list.map((id) => provinces[id].name).join(", ");
for (const { name, units } of Object.values(powers)) {
  const of = (kind) => names(units.filter((u) => u[0] === kind).map((u) => u[1]));
  assert(rules.includes(`| ${name} | ${of("army")} | ${of("fleet")} |`), `docs/rules.md 3.1 has another setup for ${name}`);
}
const listed = rules.match(/centers are neutral and empty: (.+)\./)?.[1].split(/, | and /) ?? [];
assert.deepEqual(listed.sort(), neutral.map((id) => provinces[id].name).sort(), "docs/rules.md 3.1 lists other neutral centers");

// One unit is enough once the unit that starts there has left.
console.log("\nhome centers one unit can walk into in year 1 once they are empty (no convoys)");
for (const [target, owner] of Object.entries(homeOwner)) {
  const ways = Object.entries(powers).filter(([p]) => p !== owner).flatMap(([p, { units }]) => units.flatMap(([kind, at]) => [...adj[kind][at]].filter((n) => adj[kind][n].has(target)).map((n) => `${p} ${at}-${n}`)));
  if (ways.length) console.log(`${target} (${owner}): ${ways.join(", ")}`);
}
console.log("\nall checks passed");
