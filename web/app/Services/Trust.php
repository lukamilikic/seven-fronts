<?php

namespace App\Services;

use Illuminate\Support\Arr;

/** "Who do you trust?", the first demo: two choices for France, one of them against a liar. The visitor's session keeps it. */
class Trust
{
    public function __construct(private Resolver $resolver, private GameService $games) {}

    /** The rumor points at the liar three times out of four, so it helps without giving the answer. */
    public function start(): array
    {
        [$liar, $honest] = Arr::shuffle(['DE', 'GB']);

        return ['liar' => $liar, 'rumor' => random_int(1, 4) > 1 ? $liar : $honest, 'rounds' => []];
    }

    /** What the visitor may answer now: whom to believe, then what to do with their own promise. */
    public function choices(array $game): array
    {
        return [['GB', 'DE'], ['keep', 'break']][count($game['rounds'])] ?? [];
    }

    /** The board of the round that is being decided. */
    public function board(array $game): array
    {
        $second = $game['rounds'] !== [];
        // France may have lost the Low Countries. A year later it has them back.
        $centers = ['LOW' => 'FR'] + ($second ? $game['rounds'][0]['after']['centers'] : ['RHI' => 'DE'] + $this->games->opening()['centers']);
        $unit = fn (string $power, string $type, string $at) => ['power' => $power, 'type' => $type, 'at' => $at];

        return [
            'year' => $second ? 1940 : 1939, 'season' => 'autumn', 'phase' => 'orders', 'centers' => $centers,
            'units' => [$unit('GB', 'fleet', 'NTH'), $unit('DE', 'army', $second ? 'HAM' : 'RHI'), $unit('FR', 'army', $second ? 'LOW' : 'PAR')],
        ];
    }

    public function play(array $game, string $choice): array
    {
        $before = $this->board($game);
        $hold = ['action' => 'hold'];
        $to = fn (string $province) => ['action' => 'move', 'to' => $province];
        $orders = $game['rounds'] === [] ? [
            ['power' => 'FR', 'at' => 'PAR'] + ($choice === 'GB' ? $hold : $to('LOW')),
            ['power' => 'DE', 'at' => 'RHI'] + ($game['liar'] === 'DE' ? $to('PAR') : $hold),
            ['power' => 'GB', 'at' => 'NTH'] + ($game['liar'] === 'GB' ? $to('LOW') : $hold),
        ] : [
            ['power' => 'FR', 'at' => 'LOW'] + ($choice === 'keep' ? ['action' => 'support', 'from' => 'NTH', 'to' => 'HAM'] : $to('RHI')),
            ['power' => 'GB', 'at' => 'NTH'] + $to('HAM'),
            ['power' => 'DE', 'at' => 'HAM'] + $hold,
        ];
        ['state' => $after, 'results' => $results] = $this->resolver->resolve($before, $orders);
        if ($after['phase'] === 'retreats') {
            $after = $this->resolver->resolve($after, [['power' => 'DE', 'at' => 'HAM', 'action' => 'retreat', 'to' => 'BER']])['state'];
        }
        $game['rounds'][] = ['choice' => $choice, 'before' => $before, 'results' => $results, 'after' => Arr::only($after, ['units', 'centers'])];

        return $game;
    }
}
