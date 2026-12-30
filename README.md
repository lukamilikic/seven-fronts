# Seven Fronts

[![Checks](https://github.com/lukamilikic/seven-fronts/actions/workflows/checks.yml/badge.svg)](https://github.com/lukamilikic/seven-fronts/actions/workflows/checks.yml)

A browser game for seven players. Promise what you like, then write your orders in secret. They all open at the same moment.

![The map after a turn has opened: arrows show everyone's orders, and the side panel lists what happened](docs/screenshot.jpg)

- **One turn a day.** Each turn takes a few minutes. A deadline passes, or everyone seals early, and all orders are resolved at once.
- **No dice.** One unit against one is a standoff. To get anywhere you need support, and usually someone else's word.
- **Letters that can be read.** Talk in private or to everyone. Each power can intercept two messages in a game.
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
| `web/` | The site: Laravel, Vue, TypeScript and PostgreSQL. Every change to a game goes through `web/app/Services/GameService.php`. |
| `resolver/` | One program that takes a board and the orders, and returns what happened. It keeps no state and touches no files or network. |
| `data/map.json` | The map as data: provinces, borders, centers and starting units. |
| `tools/` | Draws the map from that data, checks it, and tests the resolver. |

The resolver is written in Blood, a language that is still very young, so you will probably not have its compiler. You do not need it: the built program is in `resolver/build/`, with its checksum. It runs on 64-bit Intel and AMD Linux. Docker emulates that on other machines.

## Checks

```sh
docker compose run --rm cli php artisan test
cd web && npm test && npm run build
npx playwright install chromium && npm run test:browser   # needs the site running and the seeded players
node ../tools/check-map.mjs
```

GitHub runs these on every push. It also gives the resolver 5,000 random positions and compares each answer with a second, slower reading of the rules in `tools/fuzz-resolver.mjs`.

- After changing `data/map.json`, run `node tools/draw-map.mjs`. It redraws the map and lists every place where the drawing and the rules disagree.
- After changing a `.blood` file, run `resolver/build.sh` and commit the new program with its checksum. Without the compiler, open an issue or send the `.blood` change alone: the maintainer builds it. The PHP tests and the fuzz test then show whether it does what you meant.

## Put it on a server

- **HTTPS.** Browsers allow push alerts only over HTTPS or on localhost. On an iPhone, the player also has to add the site to the Home Screen.
- **Mail.** Set `MAIL_*` and `APP_URL`. Alerts, password resets and email confirmation depend on them, and nobody can join a public game without a confirmed email.
- **Push keys.** Set `VAPID_SUBJECT` to your real address, because Apple checks it. Never change the two VAPID keys afterwards, or every device has to sign up again.
- **Your account.** Set `OWNER_ID` to its number. Only that account sees feedback and reports.
- **Behind a proxy.** Set `TRUSTED_PROXIES`, or everyone seems to come from the same address.
- **Processes.** Run `php artisan queue:work --queue=turns,default --tries=1`, `php artisan queue:work --queue=alerts --tries=1`, `php artisan schedule:work` and `php artisan reverb:start`. Alerts have their own worker, so a slow mail or push service never holds up a turn. Without the `turns` queue, no turn is resolved, and without `alerts`, nobody is told anything. Without the scheduler, deadlines pass and nothing happens.
- **Monitoring.** `/up` answers with an error when a turn is more than five minutes overdue.
- **PHP.** Version 8.4.1 or newer, with `bcmath`, `pcntl` and `pdo_pgsql`.

**Privacy:** the site stores a keyed hash of the address each player last signed in from, never the address itself. When somebody reports a game, the owner sees which of its players share one. Say so in your privacy notice.

## Contributing

Bug reports and playtest notes are the most useful thing right now, above all about balance. Open an issue with the turn and the orders. For a change to the rules or the map, please open an issue before writing code. A pull request should come with a test and pass the checks above.

## License

[MIT](LICENSE)
