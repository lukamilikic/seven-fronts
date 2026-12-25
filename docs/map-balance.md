# Map balance notes

Map: `data/map.json`. The distances come from `node tools/check-map.mjs`, which also fails if a design rule is broken. The win rates come from bot games, described at the end.

## At a glance

- A flat map, not a globe. The US is at the left end and Japan at the right end, with the Soviet Union across the top between Europe and Japan. Nothing crosses the Pacific: New York to Tokyo is 7 fleet moves, around Africa.
- 88 provinces: 10 land, 55 coast, 23 sea.
- 34 supply centers: 22 home (4 for France, 3 for everyone else) and 12 neutral. 18 wins.
- 22 starting units, one in each home center.

| Power | Home centers and starting units | Can attack a home center of (moves) | Neutral centers reachable in year 1 |
|---|---|---|---|
| United States | fleet New York, army Gulf States, fleet Philippines | JP 2, GB 3, FR 3, SU 4, IT 4, DE 4 | none |
| Soviet Union | fleet Leningrad, army Moscow, army Vladivostok | JP 2, DE 2, IT 4, GB 4, FR 4 | Poland, Denmark, Central Asia |
| Japan | fleet Tokyo, army Kyushu, army Manchuria | US 2, SU 2, GB 4 | Yangtze Delta |
| Italy | army Milan, fleet Rome, army Tripoli | DE 2, FR 2, US 4, SU 4, GB 4 | Bavaria, Balkans, Iberia, Rhineland, East Africa |
| Germany | fleet Hamburg, army Berlin, army Vienna | SU 2, IT 2, GB 2, FR 2, US 4 | Low Countries, Bavaria, Denmark, Poland, Balkans, Rhineland |
| Britain | fleet London, army Clydeside, army Bengal | DE 2, FR 2, US 4, SU 4, JP 4 | Bombay, Low Countries, Denmark |
| France | army Paris, fleet Bordeaux, fleet Algiers, fleet Morocco | IT 2, DE 2, GB 2, US 3 | Iberia, Low Countries, Rhineland, Brazil, Bavaria |

"Moves" means the fewest order phases for one starting unit to enter that center on an empty board, without convoys. Two game years are 4 moves.

## Why it is built this way

- **Russia links the two halves.** It faces Germany in the west and Japan in the east. It can be attacked from both ends, and it can also strike at both.
- **Forward home centers keep the US and Japan in the game.** With no Pacific crossing, the Philippines are the US link to Japan. Bengal links Britain to Japan through China.
- **The US cannot sit out.** Its fleet is three moves from Britain and France, and it has to cross the sea to find a neutral center.
- **Nobody is attacked on turn one.** No unit starts next to another power's home center, so spring 1939 is for talking and positioning.
- **Every neutral center is contested.** At least four powers can reach each one within two years.
- **Most neutral centers lie where powers meet.** An earlier version had seven around Japan and in the south. In bot games Japan then came first half the time, while Germany and France fought over too few.
- **Straits matter.** Egypt, Turkey, Denmark and Hamburg connect seas, so holding them controls fleet traffic.

## Known weak spots

1. **The US starts slowly.** It cannot reach any neutral center in year 1. Brazil, Iberia, East Africa and the Yangtze Delta take three moves. In return, bots hardly ever knock it out within 15 years.
2. **Russia can be hit from both ends.** In year 1 Germany can attack Leningrad two against one, and Japan can do the same at Vladivostok. Moscow's army can help defend only one of them. This is accepted by design, but it makes early talks with Germany and Japan vital.
3. **The Philippines are cut off.** Help from New York has to sail around Africa or through Egypt, so in practice the US must build there.
4. **Japan depends on alliances.** It has one neutral center in reach in year 1. Bots put it first about 10% of the time when nobody allies, and 20 to 25% when they do.
5. **Britain is the reverse.** About 18% without alliances, and 7 to 9% with them. Bengal is also far from London, and Britain cannot easily reinforce it except by building there.
6. **Other exposed home centers in year 1.** One power can attack these with two units: Milan (by Germany), Berlin (by the Soviet Union) and Algiers (by Italy).
7. **Germany sits among the most neutral centers and the most rivals.** Six are in reach in year 1, and others can contest every one of them.
8. **Some places need fleets.** Armies from Europe and Asia can reach the Americas, the Philippines and the British and Japanese home islands only by convoy.
9. **The board is large for 22 units.** Early turns may feel empty, and defensive lines that cannot be broken have not been studied.

## Bot games

Bots played the real resolver for up to 15 years. All seven play alike, in five styles: alone, careful, loyal allies, allies who betray, and everyone against the leader. "First" means reaching 18 centers, or holding the most when time ran out, which is how most games ended. An even split is 14.3%.

| First (%) | US | SU | JP | IT | DE | GB | FR |
|---|---|---|---|---|---|---|---|
| Earlier map, 1,800 games | 13 | 3 | 51 | 24 | 2 | 5 | 2 |
| This map, 3,700 games | 10 | 13 | 17 | 16 | 15 | 12 | 17 |

Bots do not negotiate, and they ally at random, so this shows large flaws and not fine ones. Differences of a few points mean little. Real balance needs playtests.
