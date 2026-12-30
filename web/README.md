# The site

Laravel, with Vue pages through Inertia. Setup and checks are in the [main README](../README.md).

| Where | What |
|---|---|
| `app/Services/GameService.php` | The only way a turn changes: orders, resolving, votes, giving up |
| `app/Services/Lobby.php` | Starting, joining, leaving and taking over a seat |
| `app/Services/Deadlines.php` | When a phase ends, and everything that moves it |
| `app/Services/Endings.php` | When a game is over, and what it does to the ratings |
| `app/Services/Resolver.php` | Runs the resolver program |
| `app/Services/ComputerPlayer.php` | Writes orders for computer players |
| `app/Services/Messenger.php` | Conversations and intercepts |
| `app/Jobs/SendAlert.php` | Who is told what, and when. Push first, then email for players that no push can reach |
| `resources/js/WorldMap.vue` | The map, and the replay of a turn |
| `resources/js/drafting.ts` | Writing orders on the map |
| `resources/js/drafts.ts` | Keeping them safe: saving, two windows, a lost connection |
| `resources/js/ideas.ts` | Trying out orders for the whole board |
| `resources/js/explain.ts` | Why an order failed, and what a turn meant for one player |
| `resources/js/map-shapes.json` | Made by `tools/draw-map.mjs`. Do not edit it by hand |
