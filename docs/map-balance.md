# Map balance notes

Map: `data/map.json`. The distances come from `node tools/check-map.mjs`, which also fails if a design rule is broken. The win rates come from bot games, described at the end.

## At a glance

- A flat map, not a globe. The US is at the left end and Japan at the right end, with the Soviet Union across the top between Europe and Japan. Nothing crosses the Pacific: New York to Tokyo is 6 fleet moves, around Africa.
- 88 provinces: 10 land, 55 coast, 23 sea.
- 34 supply centers: 22 home (4 for France, 3 for everyone else) and 12 neutral. 18 wins.
- 22 starting units, one in each home center.

| Power | Home centers and starting units | Can attack a home center of (moves) | Neutral centers reachable in year 1 |
|---|---|---|---|
| United States | fleet New York, army Gulf States, fleet Philippines | JP 2, GB 3, FR 3, SU 4, IT 4, DE 4 | Central America, Brazil, Formosa |
| Soviet Union | fleet Leningrad, army Moscow, army Vladivostok | JP 2, DE 2, IT 4, GB 4, FR 4 | Poland, Denmark, Central Asia |
| Japan | fleet Tokyo, army Kyushu, army Manchuria | US 2, SU 2, GB 4 | Yangtze Delta, Formosa |
| Italy | army Milan, fleet Rome, army Tripoli | DE 2, FR 2, US 4, SU 4, GB 4 | Bavaria, Balkans, Rhineland |
| Germany | fleet Hamburg, army Berlin, army Vienna | SU 2, IT 2, GB 2, FR 2, US 4 | Low Countries, Bavaria, Denmark, Poland, Balkans, Rhineland |
| Britain | fleet London, army Clydeside, army Bengal | DE 2, FR 2, US 4, SU 4, JP 4 | Bombay, Low Countries, Denmark |
| France | army Paris, fleet Bordeaux, fleet Algiers, fleet Morocco | IT 2, DE 2, GB 2, US 3 | Low Countries, Rhineland, Brazil, Bavaria |

"Moves" means the fewest order phases for one starting unit to enter that center on an empty board, without convoys. Two game years are 4 moves.

## Why it is built this way

- **Russia links the two halves.** It faces Germany in the west and Japan in the east. It can be attacked from both ends, and it can also strike at both.
- **Forward home centers keep the US and Japan in the game.** With no Pacific crossing, the Philippines are the US link to Japan. Bengal links Britain to Japan through China.
- **The US cannot sit out.** Its fleet is three moves from Britain and France, and two of the three neutral centers in its reach are contested early: Brazil by France, Formosa by Japan. Central America gives it a sure start. Without that center it led only 5% of bot games at the end of 1943.
- **Everybody has at least two neutral centers in reach in year 1.** An earlier version gave the US none and Japan one, and `check-map.mjs` now refuses such a map.
- **Nobody is attacked on turn one.** No unit starts next to another power's home center, so spring 1939 is for talking and positioning.
- **Every neutral center is contested.** At least two powers can reach each one within two years, and all but Formosa and Central America have four or more.
- **Most neutral centers lie where powers meet.** An earlier version had seven around Japan and in the south. In bot games Japan then came first half the time, while Germany and France fought over too few.
- **Straits matter.** Egypt, Turkey, Denmark and Hamburg connect seas, so holding them controls fleet traffic.

## Known weak spots

1. **The US is the safest seat.** Its corner has three centers (New York, Gulf States, Central America), is far from everyone and is hard to break into. In bot games the US was down to one center or none in 1% of the games after 1946, against 13% to 31% for the others, and it had the most centers on average. It still leads only 15% to 18% of the games, but players should not leave it alone for years.
2. **Russia can be hit from both ends.** In year 1 Germany can attack Leningrad two against one, and Japan can do the same at Vladivostok. Moscow's army can help defend only one of them. This is accepted by design, but it makes early talks with Germany and Japan vital.
3. **The Philippines are cut off.** Help from New York has to sail around Africa or through Egypt, so in practice the US must build there.
4. **Japan has one center to itself.** Yangtze Delta is its own in year 1, but Formosa is a race with the US, and Vladivostok means war with the Soviet Union.
5. **Bengal is far from London.** Britain cannot easily reinforce it except by building there.
6. **Other exposed home centers in year 1.** One power can attack these with two units: Milan (by Germany), Berlin (by the Soviet Union) and Algiers (by Italy).
7. **Germany sits among the most neutral centers and the most rivals.** Six are in reach in year 1, and others can contest every one of them.
8. **Some places need fleets.** Armies from Europe and Asia can reach the Americas, the Philippines and the British and Japanese home islands only by convoy.
9. **The board is large for 22 units.** Early turns may feel empty. Defensive lines that cannot be broken have not been studied. A draw after three still years (rule 11.4) ends the games they would block.

## Openings worth knowing

Three powers can carry an army in the first year, which their starting units invite:

- **United States:** fleet New York to the Caribbean Sea in spring. In autumn it carries the army from the Gulf States to Brazil.
- **Britain:** fleet London to the North Sea in spring. In autumn it carries the army from Clydeside to Denmark or the Low Countries.
- **Japan:** fleet Tokyo to the Philippine Sea in spring. In autumn it carries the army from Kyushu to Formosa.

## Bot games

Bots played the real resolver. All seven play alike and do not negotiate. "Leads" means the most centers of all, with ties shared out. An even split is 14.3%.

| 6,845 games | US | SU | JP | IT | DE | GB | FR |
|---|---|---|---|---|---|---|---|
| Average centers after 1939 | 4.5 | 4.4 | 3.6 | 3.8 | 4.2 | 4.2 | 5.4 |
| Leads after 1943, % | 15 | 14 | 13 | 10 | 9 | 21 | 18 |
| Leads after 1946, % | 18 | 14 | 17 | 12 | 9 | 15 | 14 |
| Average centers after 1946 | 6.4 | 4.7 | 4.8 | 4.7 | 4.1 | 4.9 | 4.1 |
| One center or none after 1946, % | 1 | 18 | 24 | 17 | 21 | 13 | 31 |

Two or more powers were tied for the lead in 23% of the games after 1943, and in 14% after 1946.

Moving one neutral center from Poland, Bavaria or the Balkans to Egypt or the Levant was tried in four versions, with about 430 games each. None was more even, and Germany led less often in all of them.

The East Indies are nobody's goal, which leaves the south quiet. Making them a center, alone or together with changes in Europe, was tried in four versions with about 5,000 games each. Japan then led 23 to 28% of the games after 1946, against 17% now. So they stay as they are.

These bots convoy over one fleet at a time and never make deals. So the numbers show large flaws and not fine ones, and real balance needs playtests. France starts with four centers and gains fastest, but it also falls furthest: it is the one to watch. Germany has the most neighbors and does worst against bots that attack whoever is near. Among people it can talk to them.
