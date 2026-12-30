<?php

namespace App\Services;

use Illuminate\Support\Arr;

/**
 * Eight lessons in twelve steps, all played as France and settled by the real resolver.
 *
 * A step without units goes on from the position its predecessor's solution leads to.
 */
class Tutorial
{
    public const POWER = 'FR';

    /**
     * others: what the other powers do. solution: orders that pass, also used to reach the next step.
     * want: the parts of an order that matter, when more than the solution will do.
     */
    private const STEPS = [
        [
            'lesson' => 1, 'title' => 'Moving',
            'goal' => 'You play France. Move the army in Paris to the Low Countries and the fleet in Bordeaux to Iberia. Pick a unit, then pick where it goes, on the map or in the list. Seal your orders when both are ready.',
            'units' => ['FR army PAR', 'FR fleet AQU'], 'centers' => ['PAR' => 'FR', 'AQU' => 'FR'],
            'solution' => [['at' => 'PAR', 'action' => 'move', 'to' => 'LOW'], ['at' => 'AQU', 'action' => 'move', 'to' => 'IBE']],
            'done' => 'Both units moved. A unit goes one province at a time. Armies stay on land, and fleets keep to seas and coasts.',
            'hint' => 'Send Paris to the Low Countries and Bordeaux to Iberia.',
        ],
        [
            'lesson' => 2, 'title' => 'Standoffs',
            'goal' => 'The Low Countries are empty, and Germany has an army in Hamburg. Move Paris to the Low Countries.',
            'units' => ['FR army PAR', 'DE army HAM'], 'centers' => ['PAR' => 'FR', 'HAM' => 'DE'],
            'others' => [['power' => 'DE', 'at' => 'HAM', 'action' => 'move', 'to' => 'LOW']],
            'solution' => [['at' => 'PAR', 'action' => 'move', 'to' => 'LOW']],
            'done' => 'Germany wanted the same province. All orders open at the same moment, and every unit has strength 1, so neither got in and both stayed where they were.',
            'hint' => 'Move Paris to the Low Countries, and see what Germany had in mind.',
        ],
        [
            'lesson' => 3, 'title' => 'Support',
            'goal' => 'A German army now holds the Low Countries. First attack it from Paris alone, and let your fleet hold.',
            'units' => ['FR army PAR', 'FR fleet CHN', 'DE army LOW'], 'centers' => ['PAR' => 'FR', 'LOW' => 'DE'],
            'others' => [['power' => 'DE', 'at' => 'LOW', 'action' => 'hold']],
            'solution' => [['at' => 'PAR', 'action' => 'move', 'to' => 'LOW'], ['at' => 'CHN', 'action' => 'hold']],
            'done' => 'One against one is a tie, and a tie leaves the defender in place. You need more strength.',
            'hint' => 'For now, move Paris to the Low Countries and let the fleet hold. Its turn comes next.',
        ],
        [
            'lesson' => 3, 'title' => 'Support',
            'goal' => 'Attack again, this time with help. Move Paris to the Low Countries and have your fleet in the Channel support that move.',
            'others' => [['power' => 'DE', 'at' => 'LOW', 'action' => 'hold']],
            'solution' => [['at' => 'PAR', 'action' => 'move', 'to' => 'LOW'], ['at' => 'CHN', 'action' => 'support', 'from' => 'PAR', 'to' => 'LOW']],
            'done' => 'Two against one. The German army is driven out. A supporting unit stays where it is and adds 1 to the unit it helps, and it can only help into a province it could move to itself.',
            'hint' => 'Move Paris to the Low Countries first. The game then offers to add support from the Channel.',
        ],
        [
            'lesson' => 4, 'title' => 'Cutting support',
            'goal' => 'Germany is about to do the same to you: Hamburg attacks your army in the Low Countries, and the Rhineland supports it. Your army in Bavaria can stop that. Attack the Rhineland with it, and let the Low Countries hold.',
            'units' => ['FR army BAV', 'FR army LOW', 'DE army HAM', 'DE army RHI'], 'centers' => ['PAR' => 'FR', 'BAV' => 'FR', 'LOW' => 'FR', 'HAM' => 'DE', 'RHI' => 'DE'],
            'others' => [['power' => 'DE', 'at' => 'HAM', 'action' => 'move', 'to' => 'LOW'], ['power' => 'DE', 'at' => 'RHI', 'action' => 'support', 'from' => 'HAM', 'to' => 'LOW']],
            'solution' => [['at' => 'BAV', 'action' => 'move', 'to' => 'RHI'], ['at' => 'LOW', 'action' => 'hold']],
            'done' => 'Your attack on the Rhineland failed, and still it saved you. A unit that is attacked cannot give support, whether the attack gets in or not. So it was one against one, and you held. Only an attack from the very province the support is aimed at does not cut it.',
            'hint' => 'Move Bavaria to the Rhineland and let the Low Countries hold. The attack does not have to succeed.',
        ],
        [
            'lesson' => 5, 'title' => 'Convoys',
            'goal' => 'Armies cannot swim, but fleets can carry them. Britain has left London empty. Move your army from Bordeaux to London by convoy, and have your fleet in the English Channel carry it. Pick the army first: London lights up because the fleet is there.',
            'units' => ['FR army AQU', 'FR fleet CHN'], 'centers' => ['PAR' => 'FR', 'AQU' => 'FR', 'LON' => 'GB'],
            'solution' => [['at' => 'AQU', 'action' => 'move', 'to' => 'LON', 'convoy' => true], ['at' => 'CHN', 'action' => 'convoy', 'from' => 'AQU', 'to' => 'LON']],
            'want' => [['at' => 'AQU', 'action' => 'move', 'to' => 'LON'], ['at' => 'CHN', 'action' => 'convoy', 'from' => 'AQU', 'to' => 'LON']],
            'done' => 'Your army crossed in one turn. The fleet stays at sea and carries one army per turn. Several fleets in a row make a longer crossing, and they may belong to others. If one of them is driven out, the army stays where it was.',
            'hint' => 'Move Bordeaux to London, by convoy. The game then offers to carry it with your fleet.',
        ],
        [
            'lesson' => 6, 'title' => 'Retreats',
            'goal' => 'Now you are the one under attack. Italy is coming for your army in Provence with two units. Let it hold.',
            'units' => ['FR army PRO', 'IT army MIL', 'IT fleet WME'], 'centers' => ['PAR' => 'FR', 'AQU' => 'FR', 'MIL' => 'IT'],
            'others' => [['power' => 'IT', 'at' => 'MIL', 'action' => 'move', 'to' => 'PRO'], ['power' => 'IT', 'at' => 'WME', 'action' => 'support', 'from' => 'MIL', 'to' => 'PRO']],
            'solution' => [['at' => 'PRO', 'action' => 'hold']],
            'done' => 'Two against one, and this time you were the one. Your army is driven out, but not lost yet.',
            'hint' => 'Getting out of the way would be sensible, but let Provence hold this once.',
        ],
        [
            'lesson' => 6, 'title' => 'Retreats',
            'goal' => 'A unit that is driven out must retreat or disband. Choose where your army goes.',
            'solution' => [['at' => 'PRO', 'action' => 'retreat', 'to' => 'PAR']],
            'want' => [['at' => 'PRO', 'action' => 'retreat']],
            'done' => 'Your army lives to fight on. It could not have gone to Milan, where the attack came from, or into any occupied province. With nowhere to go, a unit disbands.',
            'hint' => 'That works too, but your army is gone. Choose a province for it instead.',
        ],
        [
            'lesson' => 7, 'title' => 'Autumn and builds',
            'goal' => 'It is autumn, and your units stand in two supply centers that nobody owns yet. A dot or a star on the map marks a supply center. Hold both.',
            'season' => 'autumn', 'units' => ['FR army LOW', 'FR army RHI'], 'centers' => ['PAR' => 'FR', 'AQU' => 'FR'],
            'solution' => [['at' => 'LOW', 'action' => 'hold'], ['at' => 'RHI', 'action' => 'hold']],
            'done' => 'The Low Countries and the Rhineland are yours. Centers change hands only after autumn, and only to a unit standing in them. After that you keep them until someone else is there after another autumn.',
            'hint' => 'Centers change hands after autumn. Hold in both, or you leave without them.',
        ],
        [
            'lesson' => 7, 'title' => 'Autumn and builds',
            'goal' => 'Each center feeds one unit. You have four centers and two units, so you can build two more. Pick what to build in Paris and in Bordeaux.',
            'solution' => [['at' => 'PAR', 'action' => 'build', 'unit' => 'army'], ['at' => 'AQU', 'action' => 'build', 'unit' => 'fleet']],
            'want' => [['at' => 'PAR', 'action' => 'build'], ['at' => 'AQU', 'action' => 'build']],
            'done' => 'Four centers, four units. You build only in the centers you started with, marked with a star, when they are yours and empty. Take another power\'s star, and neither of you can build there. Lose centers, and you must disband units instead. A power that owns 18 centers after an autumn wins.',
            'hint' => 'You can build two units. Pick one for Paris and one for Bordeaux.',
        ],
        [
            'lesson' => 8, 'title' => 'Promises',
            'goal' => 'A German army is back in the Low Countries, and you have one army. That is not enough, but Britain has written to you. Move Paris to the Low Countries.',
            'message' => 'Germany worries me too. Go for the Low Countries, and my fleet in the North Sea will support you.',
            'units' => ['FR army PAR', 'GB fleet NTH', 'DE army LOW'], 'centers' => ['PAR' => 'FR', 'LON' => 'GB', 'LOW' => 'DE'],
            'others' => [['power' => 'GB', 'at' => 'NTH', 'action' => 'support', 'from' => 'PAR', 'to' => 'LOW'], ['power' => 'DE', 'at' => 'LOW', 'action' => 'hold']],
            'solution' => [['at' => 'PAR', 'action' => 'move', 'to' => 'LOW']],
            'done' => 'Britain kept its word, and together you were stronger than Germany. Units can support another power as well as their own. Hardly anyone gets to 18 centers without help, so write to the others.',
            'hint' => 'Move Paris to the Low Countries, and see whether Britain does as promised.',
        ],
        [
            'lesson' => 8, 'title' => 'Promises',
            'goal' => 'It is autumn, and the Low Countries are yours. Britain writes again. Trust the message, and move your army from the Low Countries to the Rhineland, a center nobody owns yet.',
            'message' => 'The Rhineland is wide open. Go now. My fleet stays in the North Sea, you have my word.',
            'season' => 'autumn', 'units' => ['FR army LOW', 'GB fleet NTH'], 'centers' => ['PAR' => 'FR', 'LON' => 'GB', 'LOW' => 'FR'],
            'others' => [['power' => 'GB', 'at' => 'NTH', 'action' => 'move', 'to' => 'LOW']],
            'solution' => [['at' => 'LOW', 'action' => 'move', 'to' => 'RHI']],
            'done' => 'You won the Rhineland, but Britain took the Low Countries behind your back. You hoped for one more center and only swapped one for another. No promise binds anyone. Before you rely on one, ask what it costs you if it is broken. You also have two intercepts per game: each shows you one private message between other powers, and they are never told.',
            'hint' => 'Careful is good, and it would have kept your center. For this lesson, take the risk and move to the Rhineland.',
        ],
    ];

    public function __construct(private Resolver $resolver, private GameService $games) {}

    public static function count(): int
    {
        return count(self::STEPS);
    }

    /** What the player may see before sealing. The other powers' orders and the hint are not in it. */
    public function step(int $number): array
    {
        $step = self::STEPS[$number - 1];

        return [
            'number' => $number,
            'last' => $number === self::count(),
            'lesson' => $step['lesson'],
            'lessons' => self::STEPS[self::count() - 1]['lesson'],
            'title' => $step['title'],
            'goal' => $step['goal'],
            'message' => $step['message'] ?? null,
            'state' => $this->state($number),
        ];
    }

    /** Plays the orders, whatever they are, and says whether they did what the step asks for. */
    public function play(int $number, array $orders): array
    {
        $step = self::STEPS[$number - 1];
        $state = $this->state($number);
        $orders = $this->games->checkOrders($orders, $state['phase'], true);
        $passed = collect($step['want'] ?? $step['solution'])
            ->every(fn (array $want) => collect($orders)->contains(fn (array $order) => array_intersect_key($order, $want) == $want));

        $output = $this->resolve($step, $state, $orders);

        return [
            'passed' => $passed,
            'text' => $passed ? $step['done'] : $step['hint'],
            'results' => $output['results'],
            'after' => Arr::only($output['state'], ['units', 'dislodged', 'centers']),
        ];
    }

    public function solution(int $number): array
    {
        return self::STEPS[$number - 1]['solution'];
    }

    private function state(int $number): array
    {
        $step = self::STEPS[$number - 1];
        if (! isset($step['units'])) {
            return $this->resolve(self::STEPS[$number - 2], $this->state($number - 1), $this->solution($number - 1))['state'];
        }

        return [
            'year' => 1939, 'season' => $step['season'] ?? 'spring', 'phase' => 'orders', 'centers' => $step['centers'],
            'units' => array_map(fn (string $unit) => array_combine(['power', 'type', 'at'], explode(' ', $unit)), $step['units']),
        ];
    }

    private function resolve(array $step, array $state, array $orders): array
    {
        $mine = array_map(fn (array $order) => ['power' => self::POWER] + $order, $orders);

        return $this->resolver->resolve($state, [...$mine, ...$step['others'] ?? []]);
    }
}
