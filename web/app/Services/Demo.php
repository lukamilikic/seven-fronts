<?php

namespace App\Services;

/** One year, two rounds of orders, for one visitor against six computer players. Nothing is stored here: the visitor's session keeps the board. */
class Demo
{
    public const POWER = 'FR';

    public function __construct(private Resolver $resolver, private GameService $games, private ComputerPlayer $computer) {}

    public function start(): array
    {
        return $this->games->opening();
    }

    /** Once autumn has handed out the centers. Building for a year that never comes would only take time. */
    public function ended(array $state): bool
    {
        return in_array($state['phase'], ['builds', 'finished'], true) || $state['year'] > $this->resolver->map()['startYear'];
    }

    /**
     * Plays the visitor's orders, and then every phase in which they have nothing to decide.
     *
     * @return array{state: array, results: array} the next board, and what became of the orders on this one
     */
    public function play(array $state, array $orders): array
    {
        $mine = array_map(fn (array $order) => ['power' => self::POWER] + $order, $this->games->checkOrders($orders, $state['phase'], true));
        ['state' => $next, 'results' => $results] = $this->resolve($state, $mine);
        while (! $this->ended($next) && ! $this->games->deciders($next)->contains(self::POWER)) {
            $next = $this->resolve($next, [])['state'];
        }

        return ['state' => $next, 'results' => $results];
    }

    private function resolve(array $state, array $mine): array
    {
        $others = array_diff(array_keys($this->resolver->map()['powers']), [self::POWER]);

        return $this->resolver->resolve($state, array_merge($mine, ...array_map(fn (string $power) => $this->computer->orders($state, $power), array_values($others))));
    }
}
