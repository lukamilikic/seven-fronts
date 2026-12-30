// Lets seven computer players play whole games and says how even the map is. The numbers in docs/map-balance.md come from here.
//   node tools/play-bots.mjs SECONDS [MAP]      runs on every processor
// The player is web/app/Services/ComputerPlayer.php again, in short, because PHP and a new process per phase would take days.
import { readFileSync } from "node:fs";
import { availableParallelism } from "node:os";
import { isMainThread, parentPort, Worker, workerData } from "node:worker_threads";
import { board, resolve } from "./resolver.mjs";

const LAST = 1950;
const random = (n) => Math.floor(Math.random() * n);
const chance = (percent) => random(100) < percent;
const whim = () => random(121) / 100;
const pick = (list) => list[random(list.length)];
const shuffle = (list) => list.map((x) => [Math.random(), x]).sort((a, b) => a[0] - b[0]).map(([, x]) => x);

function player(map, b) {
  const memory = new Map();
  const distances = (kind, from) => {
    const key = kind + from;
    if (!memory.has(key)) {
      const steps = new Map([[from, 0]]);
      for (const [at, n] of steps) for (const p of b.next[kind][at]) if (!steps.has(p)) steps.set(p, n + 1);
      memory.set(key, steps);
    }
    return memory.get(key);
  };
  const sea = (p) => map.provinces[p].type === "sea";
  const near = (u) => b.next[u.type][u.at];
  const reaches = (u, p) => near(u).includes(p);

  function moves(state, power) {
    const wants = (p) => map.provinces[p].center && state.centers[p] !== power;
    const at = new Map(state.units.map((u) => [u.at, u]));
    const mine = shuffle(state.units.filter((u) => u.power === power));
    const own = new Set(mine.map((u) => u.at));
    const orders = new Map();
    const taken = new Set();
    const idle = () => mine.filter((u) => !orders.has(u.at));
    const foe = (p) => at.has(p) && at.get(p).power !== power;
    const open = (p) => !taken.has(p) && !own.has(p);
    const threatened = (p) => state.units.some((u) => u.power !== power && reaches(u, p));
    const give = (from, order) => orders.set(from, { power, at: from, ...order });
    const go = (from, to, more = {}) => { taken.add(to); give(from, { action: "move", to, ...more }); };

    for (const u of mine) if ((state.season === "autumn" && wants(u.at)) || (state.centers[u.at] === power && threatened(u.at) && chance(40))) give(u.at, { action: "hold" });
    const stranded = (u) => u.type === "army" && map.provinces[u.at].type === "coast" && ![...distances("army", u.at)].some(([p, n]) => n <= 2 && wants(p));
    const landings = (water, from) => b.next.fleet[water].filter((p) => p !== from && wants(p) && open(p) && !foe(p));
    for (const army of idle()) {
      if (!stranded(army)) continue;
      for (const fleet of idle()) {
        const goals = fleet.type === "fleet" && sea(fleet.at) && reaches(fleet, army.at) ? landings(fleet.at, army.at) : [];
        if (!goals.length || !chance(60)) continue;
        const to = pick(goals);
        go(army.at, to, { convoy: true });
        give(fleet.at, { action: "convoy", from: army.at, to });
        break;
      }
    }
    // One unit attacks and others support it.
    const worth = new Map();
    for (const u of idle()) for (const p of near(u)) if (!worth.has(p)) worth.set(p, (wants(p) ? 2 : 0) + (foe(p) ? 1 : 0) + whim());
    for (const [target] of [...worth].filter(([, w]) => w >= 2).sort((x, y) => y[1] - x[1])) {
      const able = idle().filter((u) => reaches(u, target));
      if (!open(target) || !able.length || (foe(target) && able.length < 2 && chance(70))) continue;
      go(able[0].at, target);
      const helpers = foe(target) ? 1 + Number(chance(50)) : Number(threatened(target) && chance(50));
      for (const u of able.slice(1, 1 + helpers)) give(u.at, { action: "support", from: able[0].at, to: target });
    }
    // Fleets come to the coast where an army waits.
    for (const army of idle()) {
      if (!stranded(army)) continue;
      for (const fleet of idle()) {
        const places = fleet.type !== "fleet" ? [] : near(fleet).filter((p) => sea(p) && open(p) && !foe(p) && b.next.fleet[p].includes(army.at) && landings(p, army.at).length);
        if (!places.length || !chance(70)) continue;
        go(fleet.at, pick(places));
        give(army.at, { action: "hold" });
        break;
      }
    }
    // The rest walk to the nearest center worth having, and not all to the same one.
    const aims = new Map();
    for (const u of idle()) {
      const far = [...distances(u.type, u.at)].filter(([p]) => wants(p)).map(([p, n]) => [p, n + (aims.get(p) ?? 0) + whim()]);
      if (!far.length) continue;
      const [goal] = far.reduce((x, y) => (y[1] < x[1] ? y : x));
      aims.set(goal, (aims.get(goal) ?? 0) + 1);
      const left = distances(u.type, goal);
      const steps = near(u).filter((p) => left.get(p) < left.get(u.at) && open(p) && !foe(p));
      if (steps.length) go(u.at, pick(steps));
    }
    for (const u of idle()) {
      const help = mine.flatMap(({ at: from }) => {
        const to = orders.get(from)?.action === "move" ? orders.get(from).to : undefined;
        return from !== u.at && reaches(u, to ?? from) ? [{ action: "support", from, ...(to && { to }) }] : [];
      });
      give(u.at, help.length ? pick(help) : { action: "hold" });
    }
    return [...orders.values()];
  }

  function retreats(state, power) {
    const wants = (p) => map.provinces[p].center && state.centers[p] !== power;
    const taken = new Set();
    return state.dislodged.filter((d) => d.power === power && d.options.length).map((d) => {
      const worth = d.options.filter((p) => !taken.has(p)).map((p) => [p, (map.provinces[p].center ? 3 : 0) - Math.min(9, ...[...distances(d.type, p)].filter(([q]) => wants(q)).map(([, n]) => n)) + whim()]);
      if (!worth.length) return { power, at: d.at, action: "disband" };
      const [to] = worth.reduce((x, y) => (y[1] > x[1] ? y : x));
      taken.add(to);
      return { power, at: d.at, action: "retreat", to };
    });
  }

  function builds(state, power) {
    const wants = (p) => map.provinces[p].center && state.centers[p] !== power;
    const owed = Object.values(state.centers).filter((p) => p === power).length - state.units.filter((u) => u.power === power).length;
    const free = map.powers[power].home.filter((h) => state.centers[h] === power && !state.units.some((u) => u.at === h));
    return shuffle(free).slice(0, Math.max(0, owed)).map((at) => {
      const pull = (kind) => [...distances(kind, at)].filter(([p]) => wants(p)).reduce((sum, [, n]) => sum + 0.5 ** n, 0) ** 2;
      const army = pull("army");
      const fleet = map.provinces[at].type === "land" ? 0 : pull("fleet");
      return { power, at, action: "build", unit: chance(Math.floor((100 * army) / Math.max(army + fleet, 0.001))) ? "army" : "fleet" };
    });
  }
  return { orders: moves, retreats, builds };
}

/** One game: how many centers each power held after every autumn, and who reached 18. */
function play(map, b, bot) {
  let state = { year: map.startYear, season: "spring", phase: "orders", units: b.names.flatMap((power) => map.powers[power].units.map(([type, at]) => ({ power, type, at }))), centers: Object.fromEntries(b.names.flatMap((p) => map.powers[p].home.map((h) => [h, p]))) };
  const years = [];
  const lost = [];
  while (state.phase !== "finished" && state.year <= LAST) {
    const { year, season, phase } = state;
    state = resolve(b, state, b.names.flatMap((p) => bot[phase](state, p))).state;
    if (season === "autumn" && phase !== "builds" && state.phase !== "retreats") {
      years.push(b.names.map((p) => Object.values(state.centers).filter((o) => o === p).length));
      if (year === map.startYear) lost.push(...b.names.flatMap((p) => map.powers[p].home.filter((h) => state.centers[h] !== p).map((h) => `${h} to ${state.centers[h]}`)));
    }
  }
  return { years, lost, winner: state.winner ?? null };
}

function report(names, games) {
  const row = (title, values) => console.log(title.padEnd(34), values.map((v) => String(v).padStart(6)).join(""));
  const mean = (f) => games.reduce((sum, g) => sum + f(g), 0) / games.length;
  const after = (g, year) => g.years[Math.min(year - 1939, g.years.length - 1)];
  const each = (f) => names.map((_, i) => mean((g) => f(g, i)));
  const tenths = (list) => list.map((v) => v.toFixed(1));
  const percent = (list) => list.map((v) => (100 * v).toFixed(1));
  /** What rule 14.3 pays if the game ends after this year. */
  const share = (g, i, year) => {
    const now = after(g, year);
    if (g.winner && g.years.length <= year - 1938) return Number(g.winner === names[i]);
    return now[i] ** 2 / now.reduce((sum, n) => sum + n * n, 0);
  };
  const ends = [1945, 1946, 1947, 1948, 1949, 1950];
  const odds = ends.map((_, k) => (2 / 3) ** k * (k === 5 ? 1 : 1 / 3)); // 11.3
  const lead = (g, i, year) => { const now = after(g, year), top = Math.max(...now); return now[i] === top ? 1 / now.filter((n) => n === top).length : 0; };
  console.log(`${games.length} games`);
  row("", names);
  row("Share of the rating, %", percent(each((g, i) => ends.reduce((sum, year, k) => sum + odds[k] * share(g, i, year), 0))));
  for (const year of [1939, 1943, 1946]) row(`Average centers after ${year}`, tenths(each((g, i) => after(g, year)[i])));
  row("Leads alone after 1939, %", percent(each((g, i) => Number(lead(g, i, 1939) === 1))));
  for (const year of [1943, 1946]) row(`Leads after ${year}, %`, percent(each((g, i) => lead(g, i, year))));
  row("One center or none after 1946, %", percent(each((g, i) => Number(after(g, 1946)[i] < 2))));
  row("Out by 1950, %", percent(each((g, i) => Number(!after(g, 1950)[i]))));
  for (const year of [1943, 1946, 1950]) console.log(`18 centers by ${year}: ${(100 * mean((g) => Number(!!g.winner && g.years.length <= year - 1938))).toFixed(1)}%`);
  console.log(`18 centers before the secret last year: ${(100 * mean((g) => ends.reduce((sum, year, k) => sum + odds[k] * Number(!!g.winner && g.years.length <= year - 1938), 0))).toFixed(1)}%`);
  const lost = {};
  for (const g of games) for (const l of g.lost) lost[l] = (lost[l] ?? 0) + 1;
  console.log(`Home centers lost in the first year: ${Object.entries(lost).sort((a, b) => b[1] - a[1]).filter(([, n]) => n > games.length / 25).map(([l, n]) => `${l} ${Math.round((100 * n) / games.length)}%`).join(", ")}`);
}

if (isMainThread) {
  const map = JSON.parse(readFileSync(process.argv[3] ?? new URL("../data/map.json", import.meta.url)));
  const seconds = Number(process.argv[2]) || 60;
  const threads = Number(process.env.THREADS) || availableParallelism();
  const parts = await Promise.all(Array.from({ length: threads }, () => new Promise((done, failed) => new Worker(new URL(import.meta.url), { workerData: { map, seconds } }).on("message", done).on("error", failed))));
  report(Object.keys(map.powers), parts.flat());
} else {
  const { map, seconds } = workerData;
  const b = board(map);
  const bot = player(map, b);
  const until = Date.now() + 1000 * seconds;
  const games = [];
  while (Date.now() < until) games.push(play(map, b, bot));
  parentPort.postMessage(games);
}
