<?php

namespace App\Services;

use Illuminate\Support\Arr;

/** One year, two rounds of orders and the builds, for one visitor against six computer players. Nothing is stored here: the visitor's session keeps the board. */
class Demo
{
    public const POWER = 'FR';

    public function __construct(private Resolver $resolver, private GameService $games, private Deciding $deciding, private ComputerPlayer $computer) {}

    public function start(): array
    {
        return $this->resolver->opening();
    }

    public function ended(array $state): bool
    {
        return $state['phase'] === 'finished' || $state['year'] > $this->resolver->map()['startYear'];
    }

    /**
     * Plays the visitor's orders, and then every phase in which they have nothing to decide.
     *
     * @return array{state: array, results: array, after: array} the next board, what became of the orders on this one, and the board right after them
     */
    public function play(array $state, array $orders): array
    {
        $mine = array_map(fn (array $order) => ['power' => self::POWER] + $order, $this->games->checkOrders($orders, $state['phase'], true));
        ['state' => $next, 'results' => $results] = $this->resolve($state, $mine);
        $after = Arr::only($next, ['units', 'dislodged', 'centers']);
        while (! $this->ended($next) && ! $this->deciding->deciders($next)->contains(self::POWER)) {
            $next = $this->resolve($next, [])['state'];
        }

        return ['state' => $next, 'results' => $results, 'after' => $after];
    }

    private function resolve(array $state, array $mine): array
    {
        $others = array_diff(array_keys($this->resolver->map()['powers']), [self::POWER]);

        return $this->resolver->resolve($state, array_merge($mine, ...array_map(fn (string $power) => $this->computer->orders($state, $power), array_values($others))));
    }
}
