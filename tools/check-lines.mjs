// Checks the defensive lines in docs/map-balance.md: whether they hold against every attack, whatever stands outside.
// Usage: node tools/check-lines.mjs
// A line is written "LAND of units, and what is inside". `NCH` holds, `EIN>JAV` supports Java Sea to hold.
// Every province outside counts as one enemy unit of the right kind, which attacks, supports or carries an army ashore.
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const { provinces, edges } = JSON.parse(readFileSync(new URL("../data/map.json", import.meta.url)));
const next = (id, kinds = ["army", "fleet"]) => new Set(kinds.flatMap((kind) => edges[kind].filter((e) => e.includes(id)).map((e) => (e[0] === id ? e[1] : e[0]))));

const LINES = {
  "East Asia": {
    units: "army VLA, army NCH, army WCH, army BEN, fleet JAV, fleet EIN>JAV, fleet BOB, fleet BUR>BOB",
    inside: "KOR SOJ TOK KYU MAN ECS PHS ECH FOR SCS SCH IDC MAL PHI",
  },
  "Northern Europe": {
    units: "army BAV, army VIE, army BER>VIE, fleet POL, fleet BLS>POL, army LEN>POL, fleet NEA, fleet NWS>NEA, fleet CHN>NEA, army AQU, fleet PAR>AQU",
    inside: "RHI HAM FIN SWE DEN MUR NOR ARC LOW NTH LON SCO",
  },
  "All of Europe": {
    units: "fleet NWS, fleet NEA>IBE, fleet SCO>NEA, army IBE, fleet PRO>IBE, army RME, army MIL>RME, fleet TUR>BAL, army BAL>TUR, fleet CAU>TUR, fleet ROM>TUR, army VIE>BAL, army MOS>VOL, army VOL",
    inside: "FIN LEN SWE BLS MUR BER DEN ARC HAM POL BAV NOR LOW NTH RHI LON CHN UKR PAR AQU BLK",
  },
};

for (const [name, line] of Object.entries(LINES)) {
  const units = new Map(line.units.split(", ").map((u) => { const [, kind, at, helped] = u.match(/^(army|fleet) (\w+)(?:>(\w+))?$/); return [at, { kind, helped }]; }));
  const ours = new Set([...units.keys(), ...line.inside.split(" ")]);
  const outside = (id) => [...next(id)].filter((n) => !ours.has(n));
  for (const id of ours) assert(units.has(id) || !outside(id).length, `${name}: ${id} is open`);
  for (const [at, { kind, helped }] of units) {
    assert(provinces[at].type !== (kind === "army" ? "sea" : "land"), `${name}: ${kind} in ${at}`);
    if (helped) assert(units.has(helped) && next(at, [kind]).has(helped), `${name}: ${at} cannot help ${helped}`);
    const attackers = outside(at);
    const helpers = [...units].filter(([, u]) => u.helped === at).map(([id]) => id);
    // Each enemy that cuts a support is one that does not attack. They cut with whoever has nothing better to do.
    const exposed = helpers.filter((h) => outside(h).length);
    for (let mask = 0; mask < 1 << exposed.length; mask++) {
      const cut = exposed.filter((_, i) => (mask >> i) & 1);
      const least = (left, used) => {
        if (!left.length) return used.filter((u) => attackers.includes(u)).length;
        return Math.min(...outside(left[0]).filter((o) => !used.includes(o)).map((o) => least(left.slice(1), [...used, o])), Infinity);
      };
      const strength = attackers.length - least(cut, []);
      assert(strength <= 1 + helpers.length - cut.length, `${name}: ${at} falls when ${cut.join(", ") || "nobody"} is cut`);
    }
  }
  const centers = [...ours].filter((id) => provinces[id].center);
  assert(units.size <= centers.length, `${name}: more units than centers`);
  console.log(`${name}: ${units.size} units hold ${centers.length} centers (${centers.map((id) => provinces[id].name).join(", ")})`);
}
