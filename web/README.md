# The site

Laravel, with Vue pages through Inertia. Setup and checks are in the [main README](../README.md).

| Where | What |
|---|---|
| `app/Services/GameService.php` | The only way a game changes: joining, orders, resolving, endings |
| `app/Services/Resolver.php` | Runs the resolver program |
| `app/Services/ComputerPlayer.php` | Writes orders for computer players |
| `app/Services/Messenger.php` | Conversations and intercepts |
| `app/Jobs/SendAlert.php` | Who is told what, and when. Push first, then email for players that no push can reach |
| `resources/js/WorldMap.vue` | The map, and the replay of a turn |
| `resources/js/drafting.ts` | Writing orders on the map |
| `resources/js/explain.ts` | Why an order failed, and what a turn meant for one player |
| `resources/js/map-shapes.json` | Made by `tools/draw-map.mjs`. Do not edit it by hand |
