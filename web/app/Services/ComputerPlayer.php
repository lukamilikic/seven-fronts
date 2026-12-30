<?php

namespace App\Services;

use Illuminate\Support\Arr;

/**
 * Plays one power: takes what is near and unowned, attacks in strength, guards what is threatened, and ships armies overseas.
 *
 * It sees only the board, never what anyone else has ordered.
 * shortcut: a convoy uses one fleet, never a chain, and it writes no messages.
 */
class ComputerPlayer
{
    /** Kind of unit => province => its neighbors. */
    private array $next = ['army' => [], 'fleet' => []];

    private array $map;

    public function __construct(Resolver $resolver)
    {
        $this->map = $resolver->map();
        foreach ($this->map['edges'] as $kind => $edges) {
            foreach ($edges as [$a, $b]) {
                $this->next[$kind][$a][] = $b;
                $this->next[$kind][$b][] = $a;
            }
        }
    }

    public function orders(array $state, string $power): array
    {
        $orders = match ($state['phase']) {
            'orders' => $this->moves($state, $power),
            'retreats' => $this->retreats($state, $power),
            'builds' => $this->builds($state, $power), // the resolver picks who disbands
            default => [],
        };

        return array_map(fn (array $order) => ['power' => $power] + $order, $orders);
    }

    private function moves(array $state, string $power): array
    {
        $board = array_column($state['units'], null, 'at');
        $mine = Arr::shuffle(array_filter($board, fn (array $u) => $u['power'] === $power));
        $mine = array_column($mine, null, 'at');
        $orders = [];
        /** @var array<string, true> $taken */
        $taken = []; // where one of these units is already going

        $foe = fn (string $p) => isset($board[$p]) && $board[$p]['power'] !== $power;
        // By reference, because an arrow function would copy the list while it is still empty.
        $open = function (string $p) use (&$taken, $mine) {
            return ! isset($taken[$p]) && ! isset($mine[$p]);
        };
        $threatened = fn (string $p) => collect($board)->contains(fn (array $u) => $u['power'] !== $power && $this->reaches($u, $p));

        foreach ($mine as $at => $unit) {
            $taking = $state['season'] === 'autumn' && $this->wants($state, $power, $at);
            $guarding = ($state['centers'][$at] ?? null) === $power && $threatened($at) && $this->chance(40);
            if ($taking || $guarding) {
                $orders[$at] = ['at' => $at, 'action' => 'hold'];
            }
        }

        // Armies with nothing to win on foot go by sea, over a fleet that lies ready.
        $stranded = fn (array $unit) => $unit['type'] === 'army' && $this->isStranded($state, $power, $unit['at']);
        $landings = fn (string $sea, string $from) => array_filter($this->next['fleet'][$sea] ?? [], fn (string $p) => $p !== $from
            && $this->wants($state, $power, $p) && $open($p) && ! $foe($p));
        foreach (array_diff_key($mine, $orders) as $at => $army) {
            foreach ($stranded($army) ? array_diff_key($mine, $orders) : [] as $sea => $fleet) {
                if ($fleet['type'] === 'fleet' && $this->isSea($sea) && $this->reaches($fleet, $at) && ($goals = $landings($sea, $at)) && $this->chance(60)) {
                    $to = Arr::random($goals);
                    $taken[$to] = true;
                    $orders[$at] = ['at' => $at, 'action' => 'move', 'to' => $to, 'convoy' => true];
                    $orders[$sea] = ['at' => $sea, 'action' => 'convoy', 'from' => $at, 'to' => $to];
                    break;
                }
            }
        }

        // Attacks: one unit moves and others support it.
        $worth = [];
        foreach (array_diff_key($mine, $orders) as $unit) {
            foreach ($this->neighbors($unit) as $p) {
                $worth[$p] ??= ($this->wants($state, $power, $p) ? 2 : 0) + ($foe($p) ? 1 : 0) + $this->whim();
            }
        }
        arsort($worth);
        foreach (array_keys(array_filter($worth, fn (float $w) => $w >= 2)) as $target) {
            $near = array_values(array_filter(array_diff_key($mine, $orders), fn (array $u) => $this->reaches($u, $target)));
            if (! $open($target) || ! $near || ($foe($target) && count($near) < 2 && $this->chance(70))) {
                continue;
            }
            $taken[$target] = true;
            $orders[$near[0]['at']] = ['at' => $near[0]['at'], 'action' => 'move', 'to' => $target];
            $helpers = $foe($target) ? 1 + (int) $this->chance(50) : (int) ($threatened($target) && $this->chance(50));
            foreach (array_slice($near, 1, $helpers) as $unit) {
                $orders[$unit['at']] = ['at' => $unit['at'], 'action' => 'support', 'from' => $near[0]['at'], 'to' => $target];
            }
        }

        // The others are brought to the coast they wait on.
        foreach (array_diff_key($mine, $orders) as $at => $army) {
            foreach ($stranded($army) ? array_diff_key($mine, $orders) : [] as $sea => $fleet) {
                $places = $fleet['type'] !== 'fleet' ? [] : array_filter($this->neighbors($fleet), fn (string $p) => $this->isSea($p) && $open($p) && ! $foe($p)
                    && in_array($at, $this->next['fleet'][$p], true) && $landings($p, $at));
                if ($places && $this->chance(70)) {
                    $to = Arr::random($places);
                    $taken[$to] = true;
                    $orders[$sea] = ['at' => $sea, 'action' => 'move', 'to' => $to];
                    $orders[$at] = ['at' => $at, 'action' => 'hold'];
                    break;
                }
            }
        }

        // The rest walk towards the nearest center worth having, and not all to the same one.
        $aims = [];
        foreach (array_diff_key($mine, $orders) as $at => $unit) {
            $far = [];
            foreach ($this->distances($unit['type'], $at) as $p => $steps) {
                if ($this->wants($state, $power, $p)) {
                    $far[$p] = $steps + ($aims[$p] ?? 0) + $this->whim();
                }
            }
            if (! $far) {
                continue;
            }
            $goal = array_search(min($far), $far, true);
            $aims[$goal] = ($aims[$goal] ?? 0) + 1;
            $left = $this->distances($unit['type'], $goal);
            $steps = array_filter($this->neighbors($unit), fn (string $p) => $left[$p] < $left[$at] && $open($p) && ! $foe($p));
            if ($steps) {
                $to = Arr::random($steps);
                $taken[$to] = true;
                $orders[$at] = ['at' => $at, 'action' => 'move', 'to' => $to];
            }
        }

        // Whoever has nothing to do helps a neighbor.
        foreach (array_diff_key($mine, $orders) as $at => $unit) {
            $help = [];
            foreach ($mine as $from => $other) {
                $to = ($orders[$from]['action'] ?? null) === 'move' ? $orders[$from]['to'] : null;
                if ($from !== $at && $this->reaches($unit, $to ?? $from)) {
                    $help[] = ['at' => $at, 'action' => 'support', 'from' => $from] + ($to ? ['to' => $to] : []);
                }
            }
            $orders[$at] = $help ? Arr::random($help) : ['at' => $at, 'action' => 'hold'];
        }

        return array_values($orders);
    }

    private function retreats(array $state, string $power): array
    {
        $driven = array_filter($state['dislodged'], fn (array $d) => $d['power'] === $power && $d['options'] !== []);

        // Into a center if there is one, else to wherever the next center is nearest. Two units in one place would both be lost.
        $taken = [];
        $orders = [];
        foreach ($driven as $unit) {
            $worth = [];
            foreach (array_diff($unit['options'], $taken) as $p) {
                $center = $this->map['provinces'][$p]['center'] ?? false;
                $near = collect($this->distances($unit['type'], $p))->filter(fn (int $steps, string $q) => $this->wants($state, $power, $q))->min() ?? 9;
                $worth[$p] = ($center ? 3 : 0) - $near + $this->whim();
            }
            arsort($worth);
            $to = array_key_first($worth);
            $orders[] = ['at' => $unit['at'], 'action' => $to ? 'retreat' : 'disband'] + ($to ? ['to' => $to] : []);
            $taken[] = $to;
        }

        return $orders;
    }

    private function builds(array $state, string $power): array
    {
        $occupied = array_column($state['units'], 'at');
        $owed = count(array_keys($state['centers'], $power, true)) - count(array_keys(array_column($state['units'], 'power'), $power, true));
        $free = array_filter($this->map['powers'][$power]['home'], fn (string $h) => ($state['centers'][$h] ?? null) === $power && ! in_array($h, $occupied, true));

        return array_map(function (string $home) use ($state, $power) {
            // The kind of unit with more to win nearby is the likelier one.
            $pull = fn (string $kind) => collect($this->distances($kind, $home))
                ->filter(fn (int $steps, string $p) => $this->wants($state, $power, $p))->sum(fn (int $steps) => 0.5 ** $steps) ** 2;
            $army = $pull('army');
            $fleet = $this->map['provinces'][$home]['type'] === 'land' ? 0 : $pull('fleet');

            return ['at' => $home, 'action' => 'build', 'unit' => $this->chance((int) (100 * $army / max($army + $fleet, 0.001))) ? 'army' : 'fleet'];
        }, array_slice(Arr::shuffle($free), 0, max(0, $owed)));
    }

    // ---- the board ----

    /** Whether an army stands on a coast with no center worth having within two moves. */
    private function isStranded(array $state, string $power, string $at): bool
    {
        return $this->map['provinces'][$at]['type'] === 'coast'
            && ! collect($this->distances('army', $at))->contains(fn (int $steps, string $p) => $steps <= 2 && $this->wants($state, $power, $p));
    }

    private function isSea(string $province): bool
    {
        return $this->map['provinces'][$province]['type'] === 'sea';
    }

    private function wants(array $state, string $power, string $province): bool
    {
        return ($this->map['provinces'][$province]['center'] ?? false) && ($state['centers'][$province] ?? null) !== $power;
    }

    private function neighbors(array $unit): array
    {
        return $this->next[$unit['type']][$unit['at']] ?? [];
    }

    private function reaches(array $unit, string $province): bool
    {
        return in_array($province, $this->neighbors($unit), true);
    }

    /** @return array<string, int> moves to every province this kind of unit can get to */
    private function distances(string $kind, string $from): array
    {
        $steps = [$from => 0];
        for ($queue = [$from]; $queue;) {
            $at = array_shift($queue);
            foreach ($this->next[$kind][$at] ?? [] as $p) {
                if (! isset($steps[$p])) {
                    $steps[$p] = $steps[$at] + 1;
                    $queue[] = $p;
                }
            }
        }

        return $steps;
    }

    // ---- so that no two games are alike ----

    private function chance(int $percent): bool
    {
        return random_int(1, 100) <= $percent;
    }

    private function whim(): float
    {
        return random_int(0, 120) / 100;
    }
}
