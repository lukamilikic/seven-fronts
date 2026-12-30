# Seven Fronts

[![Checks](https://github.com/lukamilikic/seven-fronts/actions/workflows/checks.yml/badge.svg)](https://github.com/lukamilikic/seven-fronts/actions/workflows/checks.yml)

A browser game for seven players. Promise what you like, then write your orders in secret. They all open at the same moment.

![The map after a turn has opened: arrows show everyone's orders, and the side panel lists what happened](docs/screenshot.jpg)

- **One turn a day.** Each turn takes a few minutes. A deadline passes, or everyone seals early, and all orders are resolved at once.
- **No dice.** One unit against one is a standoff. To get anywhere you need support, and usually someone else's word.
- **Letters that can be read.** Talk in private or to everyone, and send a plan that opens on the other player's map. Each power can intercept two messages in a game.
- **It ends.** 18 supply centers win, or everyone agrees to a draw. A last year can be set, or drawn in secret so that nobody can plan for it. Public games are rated, with a new season every three months.
- **The computer fills in.** Practice alone against six computer players, or let them take empty seats.

It plays like *Diplomacy*, with its own world map of 1939, its own rules text and its own code. It is not affiliated with that game or its publisher.

- [Rules](docs/rules.md)
- [How the map is balanced, and where it is weak](docs/map-balance.md)
- [The order resolver and its JSON format](resolver/README.md)

## Run it on your machine

You need Docker (on Windows, inside WSL) and Node 22.18 or newer. Once:

```sh
docker compose build cli
docker compose run --rm cli composer install
cp -n web/.env.example web/.env
docker compose run --rm cli php artisan key:generate
docker compose run --rm cli php artisan webpush:vapid
docker compose run --rm cli php artisan migrate --seed
cd web && npm install && npm run build
```

Then `docker compose up`, and open http://localhost:8000.

The seed makes one started game. Its players are `player1@example.test` to `player7@example.test`, all with the password `password`. For a game you can play by yourself, sign in and pick **Practice against the computer**. The demo at `/demo` needs no account.

Mail is written to `web/storage/logs/laravel.log`. On Windows, keep the `docker compose up` window open: WSL stops Ubuntu when nothing in it is in use.

## How it is put together

| Part | What it does |
|---|---|
| `web/` | The site: Laravel, Vue, TypeScript and PostgreSQL. Everything that changes a game is in `web/app/Services/`: `Lobby` until it starts and for its seats, `GameService` for orders and turns, `Endings` for results and rating. |
| `resolver/` | One program that takes a board and the orders, and returns what happened. It keeps no state and touches no files or network. |
| `data/map.json` | The map as data: provinces, borders, centers and starting units. |
| `tools/` | Draws the map from that data, checks it, tests the resolver, and lets computer players try the balance. |

The resolver is written in Blood, a language that is still very young, so you will probably not have its compiler. You do not need it: the built program is in `resolver/build/`, with its checksum, and [there is a second one in JavaScript](resolver/README.md#the-second-resolver) that gives the same answers. It runs on 64-bit Intel and AMD Linux. Docker emulates that on other machines.

## Checks

```sh
docker compose run --rm cli composer check                # code style, types and the PHP tests
cd web && npm run lint && npm test && npm run build
npx playwright install chromium && npm run test:browser   # needs the site running and the seeded players
node ../tools/check-map.mjs && node ../tools/check-lines.mjs
```

GitHub runs these on every push, and looks for known security holes in the libraries. It also gives the resolver 7,000 random positions, for orders, retreats and builds, and checks each answer twice: against a slower reading of the rules in `tools/fuzz-resolver.mjs`, and against a second resolver in JavaScript, `tools/resolver.mjs`.

- After changing `data/map.json`, run `node tools/draw-map.mjs`. It redraws the map and lists every place where the drawing and the rules disagree.
- After changing a `.blood` file, run `resolver/build.sh` and commit the new program with its checksum. Without the compiler, open an issue or send the `.blood` change alone: the maintainer builds it. The PHP tests and the fuzz test then show whether it does what you meant.

## Put it on a server

One 64-bit Intel or AMD Linux server with Docker is enough, with ports 80 and 443 open and a domain pointing at it.

```sh
cp web/.env.production.example web/.env.production    # then fill it in: each line says how
alias prod='docker compose -f compose.prod.yaml --env-file web/.env.production'
prod run --rm --build --no-deps scheduler php artisan webpush:vapid --show    # keys for push alerts, to copy into the file
prod up -d --build
```

That starts the site, the socket server for live updates, two workers for turns, one for alerts, the scheduler and PostgreSQL. The site gets its own HTTPS certificate. GitHub builds and starts these containers on every push.

- **Mail comes first.** Password resets, email confirmation and alerts depend on it, and nobody can join a public game without a confirmed address.
- **Keep the keys.** If you change `APP_KEY`, everyone is signed out. If you change the VAPID keys, every device has to sign up for alerts again.
- **Your account.** Set `OWNER_ID` to its number. Only that account sees feedback and reports.
- **Watch `/up`.** It answers with an error when a turn is more than five minutes overdue.
- **After an outage** of more than ten minutes, open turns get that time back.
- **Back up:** `prod exec -T db pg_dump -U game -Fc game > game.dump`. **Restore:** `prod exec -T db pg_restore -U game -d game --clean < game.dump`.
- **Update:** make a backup, then `git pull && prod up -d --build`. The database is migrated before the new site starts.
- **iPhones** show push alerts only after the player adds the site to the Home Screen.

**Without these containers** you need PHP 8.4.1 or newer with `bcmath`, `pcntl` and `pdo_pgsql`, a web server that passes `/app/*` on to `php artisan reverb:start`, and every process from [compose.prod.yaml](compose.prod.yaml). Without the `turns` worker or the scheduler, deadlines pass and nothing happens. Behind another proxy, set `TRUSTED_PROXIES`, or everyone seems to come from the same address and public games turn players away.

**Privacy:** `/privacy` tells players what the program stores: among other things the IP address and browser of each session while it lasts, and a keyed hash of the address they last signed in from. It describes the program and is not legal advice. Who runs the server, where, and how to reach you is for you to add.

## Contributing

Bug reports and playtest notes are the most useful thing right now, above all about balance. Open an issue with the turn and the orders. For a change to the rules or the map, please open an issue before writing code. A pull request should come with a test and pass the checks above.

## License

[MIT](LICENSE)
