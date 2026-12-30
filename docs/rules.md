# Seven Fronts: rules

## 1. Goal

1.1 Seven powers compete for 34 supply centers. A power that owns 18 or more after an autumn turn wins alone.

1.2 Players may talk, promise and lie freely. Nothing said in chat binds anyone. Only orders count.

1.3 **Intercepts.** Each power has 2 intercepts for the whole game. Each shows its player one random message from the private conversations of a power they choose. Nobody is told. The details are in 12.10.

## 2. Map

2.1 A province is **land** (inland), **coast** or **sea**. Only land and coast provinces can hold a supply center.

2.2 Armies stand in land and coast provinces and move along army edges. Fleets stand in sea and coast provinces and move along fleet edges. Two provinces can be linked for one type and not the other.

2.3 A province holds at most one unit.

2.4 A coast is one place. A fleet there may leave to any province its fleet edges allow. Egypt, Turkey, Denmark and Hamburg therefore work as canals or straits.

2.5 The map is flat. The United States is at the left end and Japan is at the right end. The Soviet Union runs across the top between Europe and Japan. Nothing wraps around: no unit can leave one edge and appear on the other.

2.6 Some neighbors are not linked, and the map draws a thick line between them. No army passes between Paris and the Rhineland: that is the Maginot Line. None passes between Algiers and Tunisia either, because of the mountains, but fleets can sail along that coast.

## 3. Setup and calendar

3.1 The game starts in spring 1939. Each power owns 3 home centers, with one unit in each:

| Power | Armies | Fleets |
|---|---|---|
| United States | Gulf States | New York, Philippines |
| Soviet Union | Moscow, Vladivostok | Leningrad |
| Japan | Kyushu, Manchuria | Tokyo |
| Italy | Milan, Tripoli | Rome |
| Germany | Berlin, Vienna | Hamburg |
| Britain | Clydeside, Bengal | London |
| France | Paris, Bordeaux | Algiers |

The other 13 centers are neutral and empty: Low Countries, Rhineland, Bavaria, Denmark, Poland, Balkans, Morocco, West Africa, Central America, Central Asia, Bombay, Yangtze Delta and Formosa.

3.2 Each year runs in this order:

1. Spring orders
2. Spring retreats
3. Autumn orders
4. Autumn retreats
5. Ownership update and victory check
6. Builds and disbands

3.3 A retreat or build phase in which nobody has a decision to make is skipped.

## 4. Orders

4.1 Every unit has strength 1. Each unit gets one order per order phase:

| Order | Meaning |
|---|---|
| Hold | Stay. |
| Move to X | Enter X along an edge of the unit's own type. |
| Move to X by convoy | An army on a coast travels to another coast province over sea fleets. |
| Support Y to hold | Add 1 to the defense of the unit in Y. |
| Support Y to X | Add 1 to the move of the unit in Y to X. |
| Convoy Y to X | A fleet in a sea province carries the army in Y to X. |

4.2 Orders are secret until the phase resolves. Then all orders are revealed and resolved at once. Submission time never matters.

4.3 A unit can support only into a province it could itself enter by a normal move. Convoys do not extend support.

4.4 A power may support or convoy units of any other power.

4.5 An impossible order counts as a hold. A unit with no order holds. Either way, the unit can be supported to hold.

4.6 A support must match what the supported unit was ordered to do. "Support to hold" matches any unit that was not ordered to move. "Support Y to X" matches only a move from Y to X, by land or by convoy. A support that does not match has no effect, and the supporter counts as holding.

4.7 A move travels by convoy only if its order says so. If the convoy fails, the army stays put. It never switches to a land route.

## 5. Resolving moves

5.1 **Attack strength** of a move is 1 plus its valid, uncut supports.

5.2 **Defense strength** of a province is:

- 0 if it is empty, or if its unit leaves successfully;
- 1 if its unit was ordered to move and failed;
- 1 plus valid, uncut hold supports if its unit was not ordered to move.

5.3 A move succeeds only if its attack strength is greater than both the defense strength of the target and the strength of every other move to the same target. Otherwise the unit stays where it was.

5.4 **Standoff.** If the strongest moves into a province are tied, none of them succeeds. A unit already there stays, even if the tied moves are each stronger than its defense.

5.5 **Head-to-head.** If two units are ordered into each other's provinces and neither travels by convoy, they cannot swap. A move succeeds only if its attack strength beats the opposing move's attack strength, as well as meeting 5.3. If at least one of the two travels by convoy, they may swap and this rule does not apply.

5.6 A unit dislodged by the unit it was fighting head-to-head has no effect on the province its attacker came from. It cannot cause a standoff there.

5.7 **Circular movement.** Three or more units moving in a closed ring all succeed, unless a move in the ring loses to, or ties with, a move from outside it. Two units may form a ring when at least one goes by convoy.

5.8 **Dislodgement.** A unit is dislodged when another unit successfully moves into its province and it did not leave.

5.9 **Own units.** A power cannot dislodge its own unit. Such a move fails. A support given by the power that owns the defending unit does not count towards dislodging it. These supports still count when comparing the move with other moves to the same province. If the unit in the target leaves successfully, none of this applies.

## 6. Cutting support

6.1 A support is cut when the supporting unit is attacked, whether or not the attack succeeds, with three exceptions:

- An attack by a unit of the same power never cuts support.
- An attack from the province the support is aimed at does not cut it, unless it dislodges the supporter.
- An army whose convoy fails (7.3, 7.5) does not cut support.

6.2 A dislodged unit's support is always cut.

6.3 Attacks do not stop a move, a hold or a convoy. Only dislodgement stops a convoy.

## 7. Convoys

7.1 An army convoys from one coast to another through one or more fleets in sea provinces. Each fleet must be ordered to convoy that exact army to that exact destination. The fleets must form an unbroken chain of fleet edges from the army's province to the destination.

7.2 A fleet in a coast province cannot convoy. A fleet carries at most one army per phase. An army cannot stop on the way.

7.3 A convoy fails if, after dislodged fleets are removed, no complete chain is left. Losing a spare fleet does no harm while another complete chain exists.

7.4 An army whose convoy fails stays put and can be attacked there with defense strength 1. It has no effect on its destination: it cuts no support, causes no standoff and dislodges nobody.

7.5 **Paradox rule.** Sometimes a convoyed army's arrival would decide whether its own convoy survives, directly or through other convoys. If that leaves the orders with no consistent result, or with more than one, every convoyed move in that loop fails as in 7.4. Everything else is then resolved normally. Ordinary circular movement (5.7) is not a paradox.

## 8. Retreats

8.1 A dislodged unit must retreat or disband. Its owner chooses in secret, and all retreats resolve together.

8.2 A unit retreats one step along an edge of its own type to a province that:

- is empty after the moves,
- was not left empty by a standoff in the same phase, and
- is not the province its attacker came from, even if the attacker came by convoy. Some similar games allow the retreat in that case. This one does not.

8.3 If two or more units retreat to the same province, all of them disband.

8.4 Retreats cannot be supported or convoyed. A unit with no legal retreat disbands, and so does one with no order or an illegal order.

## 9. Ownership

9.1 After autumn retreats, each center belongs to the power whose unit stands in it. An empty center keeps its previous owner. Passing through a center in spring changes nothing.

## 10. Builds and disbands

10.1 After the ownership update, each power compares its units with its centers.

10.2 **More centers than units:** the power may build one unit per missing unit. A build goes in one of its own original home centers that it still owns and that is empty. The map marks home centers with a star. A home center taken from another power counts as a center, but neither power can build there. Fleets need a coast. If the owner orders too many, the first valid ones count. Unused builds are lost, but the power can build again next year if it is still short.

10.3 **More units than centers:** the power must disband the difference. The owner chooses which.

10.4 **Default disbands.** If the owner orders too few, units are removed one at a time in this order:

1. the unit with the most moves to the nearest of its power's original home centers, whoever owns them now, counted along edges of its own type on an empty board (a unit that cannot reach any counts as farthest);
2. on a tie, fleets before armies;
3. on a tie, alphabetically by province code.

10.5 A power with no units and no centers is eliminated. Its player can still read messages but not write any until the game ends.

## 11. Ending the game

11.1 **Win.** A power that owns 18 or more centers after an autumn ownership update wins.

11.2 **Draw.** During any phase, any surviving player may propose a draw. Surviving players vote in secret. If all agree before the phase resolves, the game ends and they share the draw equally. Otherwise the proposal expires. Every player with a vote sees that a draw is proposed, but not by whom or how many agree. Open seats (12.5) and computer players (12.7) have no vote.

11.3 **Last year.** The host can set a last year when creating the game: 1943, 1946 or 1950. Or it can be drawn at random and in secret: from 1945 on, each year is the last with a chance of one in three, and 1950 is the last at the latest. Nobody, not even the host, learns which it is before the game ends. If nobody has won after its autumn ownership update, the power with the most centers comes first, which is recorded as a lead and not as a win. If two or more are tied for the most, only they share a draw. The rating follows 14.3 in both cases. If 11.4 applies in the same autumn, only this rule counts. Most games are decided this way, because 18 centers take long: in games between computer players, 3 in 100 got there before a secret last year, and 11 in 100 by the end of 1950.

11.4 **Stalemate.** If no center changes hands for 3 years in a row, the game ends in a draw between all surviving powers. The rating follows their centers, as in 14.3.

11.5 A game in which only computer players are left ends without a result.

## 12. Deadlines, missed turns and replacements

12.1 Every phase has a deadline set by the host when creating the game: 24, 48 or 72 hours for orders, and 12 or 24 hours for retreats and builds. The host can choose that Saturdays and Sundays do not count. They begin and end at midnight in the host's time zone, or in UTC if names are hidden, and time that is added later (12.12 to 12.14) skips them as well.

12.2 A phase resolves at its deadline, or as soon as every player who has a decision has sealed their orders. A player can break the seal until then. A private game waits for open seats (12.5) as well. A public game does not, unless only open seats have a decision.

12.3 Saved orders count at the deadline even if the player never sealed them. If only some units have orders, the others hold.

12.4 A player **misses** an order phase by having units but no saved orders at the deadline. Missed retreats disband the unit, missed builds are waived and missed disbands follow 10.4. None of these counts as a missed order phase.

12.5 After 2 missed order phases in a row, the seat is open. Its player keeps control until someone else takes the seat, and saving orders in an order phase closes it again.

12.6 The first volunteer to take an open seat gets it, unless the power has been eliminated. In a private game, a volunteer needs the invite link. The new player takes over the position as it stands and does not see the previous player's private messages or intercepted ones. Only the intercepts that are left (1.3) can still be used.

12.7 **Computer players.** The host can start a game before seven people have joined, and the computer plays the empty seats. The host can also choose that the computer plays open seats until someone takes them. Computer players follow the same rules, see only what a player in their seat would see, and never write or answer messages. Anyone who is not in the game can take over from one, as in 12.6.

12.8 A player can give up their seat at any time while their power is in the game. It is then open at once. If it is still open when the game ends in a draw, that power has no share in it. In a tie after the last year (11.3), the powers whose players are still there come first.

12.9 **Hidden names.** The host can choose that players see only each other's powers until the game is over.

12.10 **Messages.** The host chooses whether players can write to anyone, only to everyone at once, or not at all. Without private messages there are no intercepts. Once the game is over, everyone can write. A message can carry a plan: orders for any units, drawn on the reader's map. It is an idea and binds nobody. Intercepts can find any private message, so think of a plan as something a rival may read.

An intercept (1.3) shows the message with its writer and its readers, and it only looks in conversations that the chosen power is in and the player is not. Every conversation has the same chance in every phase in which something was written in it, however much that was, so small talk does not hide a secret. Only messages from the current and the previous game year can be found, and the same message never comes twice. A player can try once per phase. If there is nothing to find, the intercept is not used. An eliminated power (10.5) cannot intercept.

12.11 **Reliable players only.** The host can close a game to players who gave up more than one in five of their seats, or missed more than one in twenty order phases. One missed phase is always forgiven, practice games do not count, and new players can always join.

12.12 **More time.** Any surviving player can ask for three more days in the current phase. The deadline moves once every surviving player agrees, and by at most 12 days in one phase. As with a draw, computer players and open seats have no say. The phase still resolves early once everyone has sealed.

12.13 If the site is down for more than ten minutes, every open phase gets that time back.

12.14 **One late day.** The host can choose that the game waits once for each player: if a player has a decision and has saved nothing at the deadline, the deadline moves by 24 hours, and everyone sees for which power.

12.15 **Open messages.** The host can choose, before anyone joins, that all private messages and intercepts are shown to all players once the game is over.

12.16 A public game does not take two players who last signed in from the same address. People who share a home can play together in a private game.

## 13. Examples

| Example | Orders | Result |
|---|---|---|
| 1. Standoff | British fleet London to North Sea. German fleet Hamburg to North Sea. | 1 against 1. Both stay. |
| 2. Supported attack | German army Rhineland to Low Countries, army Hamburg supports it. French army Low Countries holds. | 2 against 1. The French army is dislodged. It cannot retreat to Rhineland. |
| 3. Cut support | As example 2, and Soviet army Berlin to Hamburg. | The support is cut. 1 against 1, nothing moves. |
| 4. Ring | Italian army Bavaria to Vienna, German army Vienna to Berlin, Soviet army Berlin to Bavaria. | All three move. |
| 5. Convoy | British army London to Norway by convoy, fleet North Sea convoys it. | The army lands in Norway. |
| 6. Broken convoy | As example 5. German fleet Hamburg to North Sea, fleet Denmark supports it. | The British fleet is dislodged and the army stays in London. |
| 7. Paradox | British army London to Low Countries by convoy, fleet North Sea convoys it. German fleet Hamburg to North Sea, fleet Low Countries supports it. | Two consistent results: the army lands and cuts the support that would break its convoy, or the convoy breaks and the army never lands. By 7.5 the army stays, the support stands and the British fleet is dislodged. |
| 8. Paradox | British army London to Norway by convoy, fleet North Sea convoys it. American fleet Norway supports North Sea to hold. German fleet Hamburg to North Sea, fleet Denmark supports it. | No consistent result: landing cuts the support that keeps the convoy alive. By 7.5 the army stays, the support stands, and 2 against 2 leaves the British fleet in place. |

## 14. Rating

14.1 Everyone starts at 1000. A rating shows how a player has done in rated games, and the list of players is sorted by it.

14.2 A game is rated if it was public and at least four of its seats belong to people when it ends.

14.3 A rated game has one point to share. Owning 18 centers brings all of it, and those who share a draw split it evenly. When the rules end the game, after the last year (11.3), also in a tie, or after three years without a change (11.4), every power that is left, unless its seat stands open (12.5), gets a part in proportion to the square of its centers: with 9, 8, 7, 5, 3 and 2 centers that is 35, 28, 21, 11, 4 and 2 hundredths. So a narrow lead is worth little more than a close second place, and holding on is worth something.

14.4 Before that, each of the seven seats is expected to get a part that depends on its rating: a player 400 points above another is expected to get ten times as much. A computer player counts as 1000. A rating changes by 100 times the difference between the part a player got and the part that was expected. Among seven equal players, 18 centers bring 86, a draw between three brings 19, and going home with nothing costs 14.

14.5 Whoever left a seat in a public game for someone else to take over pays at once for a lost game, and 15 more. Whoever took it over loses nothing in that game, and gains by how far they brought it: the part they got, less the part that the seat's centers were worth, by their squares, when they took it.

14.6 **Seasons.** Next to the list of ratings there is one for every quarter of a year, in UTC. It adds up what each rating gained and lost in that time, so everyone starts from zero. The lists for one kind of messages show the average per game instead, and a place in them takes three games. What a seat brought that was taken over (14.5) is left out, because it can only gain. Deleted accounts drop out.
