# Seven Fronts

A seven-player game of negotiation and simultaneous orders.

- [docs/rules.md](docs/rules.md): the rules
- [docs/map-balance.md](docs/map-balance.md): map reasoning and weak spots
- [resolver/README.md](resolver/README.md): the order resolver and its JSON format
- `web/`: the Laravel app. All game changes go through `web/app/Services/GameService.php`.

## Local setup

Needs Docker (on Linux or in WSL) and Node 22.18 or newer. Build the resolver first with `resolver/build.sh`, then once:

```sh
docker compose build cli
docker compose run --rm cli composer install
cp -n web/.env.example web/.env
docker compose run --rm cli php artisan key:generate
docker compose run --rm cli php artisan webpush:vapid
docker compose run --rm cli php artisan migrate --seed
cd web && npm install && npm run build
```

After that, `docker compose up` starts everything: the site at http://localhost:8000, live updates (Reverb), the queue worker that resolves phases, the scheduler that finds due phases every minute, and the database.

The seed makes one started game with seven players, `player1@example.test` to `player7@example.test`, password `password`. Local mail, such as password resets and alerts, is written to `web/storage/logs/laravel.log`.

On Windows, keep the `docker compose up` window open. WSL shuts Ubuntu down when nothing in it is in use, and the servers go with it.

## Alerts

`web/app/Jobs/SendAlert.php` decides what each player hears and when. Push goes first, and email covers players no push can reach.

Before players sign up on a real server:

- Serve the site over HTTPS. Browsers allow push only there and on localhost, and iPhones only after the site is added to the Home Screen.
- Set `VAPID_SUBJECT` to your real address (Apple checks it), and never change the two VAPID keys afterwards: every device would have to sign up again.
- Set `OWNER_ID` to the number of your own account. It alone can open `/feedback`, where players' feedback is listed.
- Set up real mail (`MAIL_*`) and `APP_URL`, which the links in emails use.
- Run the worker with `queue:work --queue=default,alerts`. Without `alerts`, nobody is told anything.
- PHP needs the `bcmath` extension. Composer refuses to install without it.

## Checks

```sh
docker compose run --rm cli php artisan test
cd web && npm test && npm run build
node tools/check-map.mjs
```

The built `resolver/build/resolver` is committed, because the server has no Blood compiler. After changing a `.blood` file, run `resolver/build.sh` and commit the new one.

After changing `data/map.json`, run `node tools/draw-map.mjs`. It redraws the map and lists every place where the drawing and the rules disagree.
