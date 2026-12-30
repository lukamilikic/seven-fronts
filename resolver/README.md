# Resolver

A pure function as a program: one JSON document in on standard input, one out on standard output. It implements `docs/rules.md`, never touches files or the network, and keeps no state.

```sh
./build.sh                                  # check, lint, test, then build native and WASI
build/resolver < input.json > output.json
```

Building needs Linux or WSL, Blood 0.0.22, clang 16+ and `wasm-ld`. `build.sh` writes `build/resolver` and `build/resolver.wasm`.

The committed `build/resolver` comes from `blood build resolver.main --release -o build/resolver`, and `build/resolver.sha256` holds its checksum. To check the copy you have, run `cd build && sha256sum -c resolver.sha256`, as GitHub does on every push. Whether another machine builds the same program byte for byte has not been tested. If yours differs, `tools/fuzz-resolver.mjs` shows whether it still gives the same answers.

## The second resolver

`tools/resolver.mjs` does the same job in JavaScript, in one file, for the day when somebody has to change a rule and cannot get the compiler. The site does not use it. GitHub gives both the same 7,000 random positions on every push, and fails if one answer differs.

To put it in place of the first, set `RESOLVER_PATH` to its full path. On a server, `docker/Dockerfile.prod` has to copy the file into the image first and install Node 24 there: the site itself needs neither. Expect each call to take about 50 milliseconds, nearly all of it for starting Node.

## Changing a rule

1. Write the rule in `docs/rules.md`.
2. Change `tools/resolver.mjs`, and the reading of the same rule in `tools/fuzz-resolver.mjs`. Write the two apart from each other, because they only prove something as long as they do not share a mistake.
3. Compare them: `node tools/fuzz-resolver.mjs gen 7000 1 > cases.jsonl`, then `second cases.jsonl > results.jsonl`, then `check cases.jsonl results.jsonl`.
4. Run the PHP tests with the second resolver: `RESOLVER_PATH=$PWD/../tools/resolver.mjs php artisan test` in `web/`, with Node 24 installed.
5. With the compiler, change the `.blood` files too, run `./build.sh` and commit the new program with its checksum. Without it, send the change as it is. On GitHub the job `second` then passes and the job `rules` fails until the maintainer has built the program, which is expected.

## Input

`{ "map": ..., "state": ..., "orders": [...] }`, where `map` is `data/map.json` as it is.

```json
{
  "year": 1939, "season": "spring", "phase": "orders",
  "units": [{ "power": "GB", "type": "fleet", "at": "LON" }],
  "centers": { "LON": "GB" }
}
```

`phase` is `orders`, `retreats`, `builds` or `finished`. Between phases, pass the returned `state` back unchanged.

| Action | Fields besides `power`, `at` and `action` |
|---|---|
| `hold` | |
| `move` | `to`, and `convoy: true` to go by convoy |
| `support` | `from` (the supported unit), `to` (leave out to support a hold) |
| `convoy` | `from` (the army), `to` |
| `retreat` | `to` |
| `build` | `unit`: `army` or `fleet` |
| `disband` | |

## Output

`{ "state": ..., "results": [...] }`. The new state already points at the next phase that needs a decision. During retreats, each entry in `state.dislodged` lists its legal `options`. After a win, `phase` is `finished` and `winner` is set.

Each result repeats the `order`, adds an `outcome`, and sets `dislodged` if the unit was driven out. Outcomes: `held`, `moved`, `bounced`, `supported`, `support_cut`, `convoyed`, `convoy_failed`, `convoy_paradox`, `no_match`, `retreated`, `built`, `disbanded`, `invalid`.

Exit status 2 means the input was refused, with the reason on standard error.
