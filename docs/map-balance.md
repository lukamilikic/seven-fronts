# Map balance notes

Map: `data/map.json`. Every number here comes from `node tools/check-map.mjs`, which also fails if a design rule is broken.

## At a glance

- A flat map, not a globe. The US is at the left end and Japan at the right end, with the Soviet Union across the top between Europe and Japan. Nothing crosses the Pacific: New York to Tokyo is 7 fleet moves, around Africa.
- 88 provinces: 10 land, 55 coast, 23 sea.
- 34 supply centers: 21 home (3 per power) and 13 neutral. 18 wins.
- 21 starting units, one in each home center.

| Power | Home centers and starting units | Can attack a home center of (moves) | Neutral centers reachable in year 1 |
|---|---|---|---|
| United States | fleet New York, army Gulf States, fleet Philippines | JP 2, GB 3, FR 3, SU 4, IT 4, DE 4 | Canada, South China, East Indies, Australia |
| Soviet Union | army Leningrad, army Moscow, fleet Vladivostok | JP 2, DE 2, US 4, IT 4 | Poland, Norway |
| Japan | fleet Tokyo, fleet Kyushu, army Manchuria | US 2, SU 2, GB 4 | South China, Yangtze Delta |
| Italy | army Milan, fleet Rome, army Tripoli | DE 2, FR 2, US 4, SU 4, GB 4 | Balkans, Egypt, Iberia |
| Germany | fleet Hamburg, army Berlin, army Vienna | SU 2, IT 2, GB 2, FR 2, US 4 | Low Countries, Poland, Balkans, Norway |
| Britain | fleet London, fleet Clydeside, army Bengal | DE 2, FR 2, US 3, SU 4, JP 4, IT 4 | Iberia, Low Countries, Norway, Persia |
| France | army Paris, fleet Bordeaux, fleet Algiers | IT 2, DE 2, GB 2, US 3 | Iberia, Low Countries |

"Moves" means the fewest order phases for one starting unit to enter that center on an empty board, without convoys. Two game years are 4 moves.

## Why it is built this way

- **Russia links the two halves.** It faces Germany in the west and Japan in the east. It can be attacked from both ends, and it can also strike at both.
- **Forward home centers keep the US and Japan in the game.** With no Pacific crossing, the Philippines are the US link to Japan. Bengal links Britain to Japan through China.
- **The US cannot sit out.** New York is three moves from Clydeside, and Clydeside is three moves from New York.
- **Nobody is attacked on turn one.** No unit starts next to another power's home center, so spring 1939 is for talking and positioning.
- **Every neutral center is contested.** At least two powers can reach each one within two years, and at least three can reach all but Australia.
- **Straits matter.** Egypt, Turkey, Denmark and Hamburg connect seas, so holding them controls fleet traffic.

## Known weak spots

1. **Russia can be hit from both ends.** In year 1 Germany can attack Leningrad two against one, and Japan can do the same at Vladivostok. Moscow's army can help defend only one of them. This is accepted by design, but it makes early talks with Germany and Japan vital.
2. **The Philippines are cut off.** Help from New York has to sail around Africa or through Egypt, so in practice the US must build there.
3. **The US mainland may be too safe.** Canada is one move away and at least three for everyone else.
4. **Japan has the quietest corner.** Four neutral centers are nearby, and only single units from the US, Russia and Britain can reach its home centers in two years.
5. **Other exposed home centers in year 1.** One power can attack these with two units: Milan (by Germany), Bordeaux (by Britain) and Algiers (by Italy).
6. **Germany can grow fast.** Three neutral centers are one move away. Its rivals must contest them early.
7. **France starts tight.** It has two neutral centers in reach in year 1, and Germany can contest one of them.
8. **Bengal is far from London.** Britain cannot easily reinforce it except by building there.
9. **Some places need fleets.** Armies can reach Brazil, the East Indies, Australia, the Philippines and the British and Japanese home islands only by convoy.
10. **The board is large for 21 units.** Early turns may feel empty, and defensive lines that cannot be broken have not been studied.

## What has not been tested

These are distance checks, not games. They ignore blocking, alliances and skill. Real balance needs playtests, or simulated games once the resolver exists. Expect to adjust edges or centers after that.
