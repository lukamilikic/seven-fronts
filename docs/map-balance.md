# Map balance notes

Map: `data/map.json`. The distances come from `node tools/check-map.mjs`, which also fails if a design rule is broken. The win rates come from bot games, described at the end.

## At a glance

- A flat map, not a globe. The US is at the left end and Japan at the right end, with the Soviet Union across the top between Europe and Japan. Nothing crosses the Pacific: New York to Tokyo is 6 fleet moves, around Africa.
- 88 provinces: 10 land, 55 coast, 23 sea.
- 34 supply centers: 22 home (4 for France, 3 for everyone else) and 12 neutral. 18 wins.
- 22 starting units, one in each home center.

| Power | Home centers and starting units | Can attack a home center of (moves) | Neutral centers reachable in year 1 |
|---|---|---|---|
| United States | fleet New York, army Gulf States, fleet Philippines | JP 2, GB 3, FR 3, SU 4, IT 4, DE 4 | Central America, Formosa |
| Soviet Union | fleet Leningrad, army Moscow, army Vladivostok | JP 2, DE 2, IT 4, GB 4, FR 4 | Poland, Denmark, Central Asia |
| Japan | fleet Tokyo, army Kyushu, army Manchuria | US 2, SU 2, GB 4 | Yangtze Delta, Formosa |
| Italy | army Milan, fleet Rome, army Tripoli | DE 2, FR 2, US 4, SU 4, GB 4 | Bavaria, Balkans, Rhineland |
| Germany | fleet Hamburg, army Berlin, army Vienna | SU 2, IT 2, GB 2, FR 2, US 4 | Low Countries, Bavaria, Denmark, Poland, Balkans, Rhineland |
| Britain | fleet London, army Clydeside, army Bengal | DE 2, FR 2, US 4, SU 4, JP 4 | Bombay, Low Countries, Denmark |
| France | army Paris, fleet Bordeaux, fleet Algiers, fleet Morocco | IT 2, DE 2, GB 2, US 3 | Low Countries, West Africa, Rhineland |

"Moves" means the fewest order phases for one starting unit to enter that center on an empty board, without convoys. Two game years are 4 moves.

## Why it is built this way

- **Russia links the two halves.** It faces Germany in the west and Japan in the east. It can be attacked from both ends, and it can also strike at both.
- **Forward home centers keep the US and Japan in the game.** With no Pacific crossing, the Philippines are the US link to Japan. Bengal links Britain to Japan through China.
- **The US cannot sit out.** Its fleet is three moves from Britain and France, and of the neutral centers near it only Central America is sure. Formosa is a race with Japan, and West Africa takes three moves by sea against France, which needs one. Without Central America it fell too far behind.
- **Everybody has at least two neutral centers in reach in year 1.** An earlier version gave the US none and Japan one, and `check-map.mjs` now refuses such a map.
- **Nobody is attacked on turn one.** No unit starts next to another power's home center, so spring 1939 is for talking and positioning.
- **Every neutral center is contested.** At least two powers can reach each one within two years, and all but Formosa and Central America have four or more.
- **Most neutral centers lie where powers meet.** An earlier version had seven around Japan and in the south. In bot games Japan then came first half the time, while Germany and France fought over too few.
- **Straits matter.** Egypt, Turkey, Denmark and Hamburg connect seas, so holding them controls fleet traffic.

## Known weak spots

1. **The US is the safest seat.** Its corner has three centers (New York, Gulf States, Central America) and is far from everyone. In bot games the US was down to one center or none in 2% of the games after 1946, against 13% to 33% for the others. But safe is not winning: it leads less often than an even share, because everything else it wants lies across an ocean.
2. **Russia can be hit from both ends.** In year 1 Germany can attack Leningrad two against one, and Japan can do the same at Vladivostok. Moscow's army can help defend only one of them. This is accepted by design, but it makes early talks with Germany and Japan vital.
3. **The Philippines are cut off.** Help from New York has to sail around Africa or through Egypt, so in practice the US must build there.
4. **Japan has one center to itself.** Yangtze Delta is its own in year 1, but Formosa is a race with the US, and Vladivostok means war with the Soviet Union.
5. **Bengal is far from London.** Britain cannot easily reinforce it except by building there.
6. **Other exposed home centers in year 1.** One power can attack these with two units: Milan (by Germany), Berlin (by the Soviet Union) and Algiers (by Italy).
7. **The south has one center.** West Africa draws ships into the South Atlantic, but the rest of Africa, South America and the Indian Ocean is a way through and not a goal. A center in East or Southern Africa was tried and was less even.
8. **Germany sits among the most neutral centers and the most rivals.** Six are in reach in year 1, and others can contest every one of them.
9. **Some places need fleets.** Armies from Europe and Asia can reach the Americas, the Philippines and the British and Japanese home islands only by convoy.
10. **The board is large for 22 units.** Early turns may feel empty. Lines that nobody can break exist, but they are long (see below), and a draw after three still years (rule 11.4) ends the games they would block.

## Openings worth knowing

Two powers can carry an army in the first year, which their starting units invite:

- **Britain:** fleet London to the North Sea in spring. In autumn it carries the army from Clydeside to Denmark or the Low Countries.
- **Japan:** fleet Tokyo to the Philippine Sea in spring. In autumn it carries the army from Kyushu to Formosa.

The United States has nowhere near to land. Its army walks to Central America, while the fleet goes from New York through the Caribbean Sea to the Middle Atlantic, next to West Africa and Morocco.

## Defensive lines

A power that is behind may try to stop losing. How small can a position be that nobody can ever break, and that feeds the units it needs? The smallest found has 8 centers, so no small power can wall itself in, the United States included. These three hold whatever stands outside, and `node tools/check-lines.mjs` checks them. "Supports" means supporting that unit to hold, every turn.

| Line | Centers held | Units |
|---|---|---|
| **East Asia.** Everything from Vladivostok to Bengal and the Philippines. | 8 | 8: armies in Vladivostok, North China, West China and Bengal. Fleets in the Java Sea (the East Indies support it) and the Bay of Bengal (Burma supports it). |
| **Northern Europe.** Bordeaux to Leningrad, with Britain and Scandinavia. | 13 | 11: armies in Bavaria, Vienna (Berlin supports it) and Bordeaux (Paris supports it). Fleets in Poland (the Baltic Sea and Leningrad support it) and the Northeast Atlantic (the Norwegian Sea and the English Channel support it). |
| **All of Europe.** The same, with Moscow, Italy and the Balkans. | 17 | 14: armies in Iberia (the Northeast Atlantic and Provence support it), Rome (Milan supports it) and the Volga (Moscow supports it), an army in the Balkans and a fleet in Turkey that support each other, with Vienna behind the Balkans and the Caucasus and Romania behind Turkey. Fleets in the Norwegian Sea, and in Clydeside to support the Northeast Atlantic. |

The last one matters most. With 17 centers out of reach, nobody outside can get to 18. So the rest of Europe can stop a leader in the east for good, but only if it works together.

## Bot games

`node tools/play-bots.mjs 60` plays about 15,000 games in a minute and prints these numbers. All seven play alike and do not negotiate. "Leads" means the most centers of all, with ties shared out. The share of the rating is what rule 14.3 pays under the usual ending, a secret last year from 1945 on. An even split is 14.3%.

| 14,634 games | US | SU | JP | IT | DE | GB | FR |
|---|---|---|---|---|---|---|---|
| **Share of the rating, %** | **16.2** | **13.8** | **16.0** | **15.9** | **12.1** | **12.8** | **13.1** |
| Average centers after 1939 | 4.1 | 4.4 | 3.6 | 4.2 | 4.0 | 4.0 | 5.9 |
| Average centers after 1946 | 5.7 | 4.7 | 5.0 | 5.3 | 4.4 | 4.7 | 4.2 |
| Leads after 1943, % | 12 | 14 | 13 | 16 | 11 | 15 | 20 |
| Leads after 1946, % | 13 | 15 | 17 | 16 | 11 | 13 | 15 |
| One center or none after 1946, % | 2 | 19 | 23 | 13 | 19 | 16 | 33 |

**How this map was chosen.** On the first version of the map the US had 19.8% of the rating and Germany 11.0%. More than a hundred changes were tried with 1,000 to 16,000 games each: every border in Europe closed one at a time, and centers moved to all parts of Africa. Two together came out best. The center in Brazil, which the US could take unseen, went to West Africa, where France, Italy, the US and Britain meet. And the border between Paris and the Rhineland closed, which gives Germany one front less.

**18 centers are rare.** 0.8% of the games had a winner by the end of 1946 and 10.9% by the end of 1950. With a secret last year it is 2.8%. So most games are decided by the count at the end, and the rules and the page for starting a game say so.

**Home centers fall early when nobody guards them.** In the first year of bot games France took London in 46% (through the English Channel), Italy took Algiers in 36%, Britain took Hamburg in 34% (through the North Sea), and Japan took Vladivostok in 30%. People talk first, but the briefing that each player gets now names these moves.

**What these numbers cannot say.** The bots carry an army over one fleet at a time, never make deals and never plan more than a turn ahead. So the numbers show large flaws and not fine ones. Nobody has tested the balance with people yet. France is the one to watch: it gains fastest, and it also loses everything most often. Germany has the most neighbors and does worst against bots that attack whoever is near. Among people it can talk to them.
