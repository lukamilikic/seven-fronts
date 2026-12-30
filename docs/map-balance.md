# Map balance notes

Map: `data/map.json`. The distances come from `node tools/check-map.mjs`, which also fails if a design rule is broken. The win rates come from bot games, described at the end.

## At a glance

- A flat map, not a globe. The US is at the left end and Japan at the right end, with the Soviet Union across the top between Europe and Japan. Nothing crosses the Pacific: New York to Tokyo is 6 fleet moves, around Africa.
- 88 provinces: 10 land, 55 coast, 23 sea.
- 34 supply centers: 21 home, 3 for each power, and 13 neutral. 18 wins.
- 21 starting units, one in each home center.

| Power | Home centers and starting units | Can attack a home center of (moves) | Neutral centers reachable in year 1 |
|---|---|---|---|
| United States | fleet New York, army Gulf States, fleet Philippines | JP 2, GB 3, FR 3, SU 4, IT 4, DE 4 | Central America, Formosa |
| Soviet Union | fleet Leningrad, army Moscow, army Vladivostok | JP 2, DE 2, IT 4, GB 4, FR 4 | Poland, Denmark, Central Asia |
| Japan | fleet Tokyo, army Kyushu, army Manchuria | US 2, SU 2, GB 4 | Yangtze Delta, Formosa |
| Italy | army Milan, fleet Rome, army Tripoli | DE 2, FR 2, US 4, SU 4, GB 4 | Bavaria, Balkans, Rhineland, Morocco |
| Germany | fleet Hamburg, army Berlin, army Vienna | SU 2, IT 2, GB 2, FR 2, US 4 | Low Countries, Bavaria, Denmark, Poland, Balkans, Rhineland |
| Britain | fleet London, army Clydeside, army Bengal | DE 2, FR 2, US 4, SU 4, JP 4 | Bombay, Low Countries, Denmark |
| France | army Paris, army Bordeaux, fleet Algiers | IT 2, DE 2, US 4, GB 4 | Low Countries, Morocco, Rhineland, West Africa |

"Moves" means the fewest order phases for one starting unit to enter that center on an empty board, without convoys. Two game years are 4 moves.

## Why it is built this way

- **Russia links the two halves.** It faces Germany in the west and Japan in the east. It can be attacked from both ends, and it can also strike at both.
- **Forward home centers keep the US and Japan in the game.** With no Pacific crossing, the Philippines are the US link to Japan. Bengal links Britain to Japan through China.
- **The US cannot sit out.** Its fleet is three moves from Britain and France, and of the neutral centers near it only Central America is sure. Formosa is a race with Japan, and Morocco and West Africa take three moves by sea, while France needs one and two. Without Central America it fell too far behind.
- **Everybody has at least two neutral centers in reach in year 1.** An earlier version gave the US none and Japan one, and `check-map.mjs` now refuses such a map.
- **Nobody is attacked on turn one.** No unit starts next to another power's home center, so spring 1939 is for talking and positioning.
- **Neutral centers are contested.** Within two years four powers or more can reach each of them, except Formosa (two) and Central America, which only the US can reach.
- **Most neutral centers lie where powers meet.** An earlier version had seven around Japan and in the south. In bot games Japan then came first half the time, while Germany and France fought over too few.
- **Straits matter.** Egypt, Turkey, Denmark and Hamburg connect seas, so holding them controls fleet traffic.

## Known weak spots

1. **The US is the safest seat.** Its corner has three centers (New York, Gulf States, Central America) and is far from everyone. It is one center short of feeding the four units it has after the first year, so it cannot live from the corner alone. In bot games the US was down to one center or none in 1% of the games after 1946, against 11% to 30% for the others. But safe is not winning: it leads less often than an even share, because everything else it wants lies across an ocean.
2. **Russia can be hit from both ends.** In year 1 Germany can attack Leningrad two against one, and Japan can do the same at Vladivostok. Moscow's army can help defend only one of them. This is accepted by design, but it makes early talks with Germany and Japan vital.
3. **The Philippines are cut off.** Help from New York has to sail around Africa or through Egypt, so in practice the US must build there.
4. **Japan has one center to itself.** Yangtze Delta is its own in year 1, but Formosa is a race with the US, and Vladivostok means war with the Soviet Union.
5. **Bengal is far from London.** Britain cannot easily reinforce it except by building there.
6. **Other exposed home centers in year 1.** One power can attack these with two units: Milan (by Germany) and Berlin (by the Soviet Union).
7. **The south has two centers.** Morocco and West Africa draw ships into the South Atlantic, but the rest of Africa, South America and the Indian Ocean is a way through and not a goal. A center in East or Southern Africa was tried and was less even.
8. **Germany sits among the most neutral centers and the most rivals.** Six are in reach in year 1, and others can contest every one of them.
9. **Some places need fleets.** Armies from Europe and Asia can reach the Americas, the Philippines and the British and Japanese home islands only by convoy.
10. **The board is large for 21 units.** Early turns may feel empty. Lines that nobody can break exist, but they are long (see below), and a draw after three still years (rule 11.4) ends the games they would block.

## Openings worth knowing

Three powers can carry an army in the first year, which their starting units invite:

- **Britain:** fleet London to the North Sea in spring. In autumn it carries the army from Clydeside to Denmark or the Low Countries.
- **Japan:** fleet Tokyo to the Philippine Sea in spring. In autumn it carries the army from Kyushu to Formosa.
- **Italy:** fleet Rome to the Western Mediterranean and army Tripoli to Tunisia in spring. In autumn the fleet carries the army to Morocco.

The United States has nowhere near to land. Its army walks to Central America, while the fleet goes from New York through the Northwest Atlantic to the Middle Atlantic, next to West Africa and Morocco.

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

| 16,571 games | US | SU | JP | IT | DE | GB | FR |
|---|---|---|---|---|---|---|---|
| **Share of the rating, %** | **16.0** | **13.8** | **16.7** | **15.0** | **11.1** | **14.9** | **12.5** |
| Average centers after 1939 | 4.1 | 4.4 | 3.6 | 4.0 | 4.0 | 4.6 | 4.6 |
| Average centers after 1946 | 5.7 | 4.7 | 5.1 | 4.9 | 4.2 | 5.2 | 4.2 |
| Leads alone after 1939, % | 1 | 5 | 0 | 3 | 3 | 4 | 16 |
| Leads after 1943, % | 9 | 13 | 14 | 14 | 9 | 24 | 17 |
| Leads after 1946, % | 12 | 14 | 19 | 15 | 9 | 17 | 14 |
| One center or none after 1946, % | 1 | 19 | 22 | 20 | 20 | 11 | 30 |

**How this map was chosen.** On the first version of the map the US had 19.8% of the rating and Germany 11.0%. More than two hundred changes were tried with 500 to 16,000 games each: borders closed one at a time and in pairs, armies in place of fleets, and centers moved. First the center in Brazil, which the US could take unseen, went to West Africa, and the border between Paris and the Rhineland closed.

France then still began with four centers and led alone after the first year in 71% of the games, and took London in 46%. So Morocco became neutral, France got an army in Bordeaux in place of a fleet, and the border between Algiers and Tunisia closed to armies, or Italy would take Algiers nearly every time. The Caribbean Sea no longer touches the Middle Atlantic, because the US gained most from the change. Now no power leads alone after 1939 in more than 16%, and London hardly ever falls in the first year. The price is that the shares lie a little further apart than before (11.1% to 16.7%, it was 12.1% to 16.2%), with Germany last. Closing the border between Paris and the Low Countries as well was tried and made it worse: France took Milan in half of all first years, and the shares ran from 8.6% to 18.9%.

**18 centers are rare.** 0.5% of the games had a winner by the end of 1946 and 9.1% by the end of 1950. With a secret last year it is 2.2%. So most games are decided by the count at the end, and the rules and the page for starting a game say so.

**Home centers fall early when nobody guards them.** In the first year of bot games Britain took Hamburg in 35% (through the North Sea), Japan took Vladivostok in 31%, Italy took Algiers in 31% (through the Western Mediterranean), France took Milan in 27% (through Provence) and the Soviet Union took Manchuria in 26%. People talk first, and the briefing that each player gets names these moves.

**What these numbers cannot say.** The bots carry an army over one fleet at a time, never make deals and never plan more than a turn ahead. So the numbers show large flaws and not fine ones. Nobody has tested the balance with people yet. France is one to watch: it loses everything most often. Germany has the most neighbors and does worst against bots that attack whoever is near. Among people it can talk to them.
