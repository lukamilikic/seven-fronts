<?php

namespace App\Services;

/** The first examples of docs/rules.md as boards and orders, settled by the real resolver so that a picture cannot disagree with the text. */
class Examples
{
    private const ATTACK = [
        'units' => ['DE army RHI', 'DE army HAM', 'FR army LOW'],
        'orders' => [['RHI', 'move', 'LOW'], ['HAM', 'support', 'LOW', 'RHI'], ['LOW', 'hold']],
    ];

    private const CONVOY = [
        'units' => ['GB army LON', 'GB fleet NTH'],
        'orders' => [['LON', 'move', 'NOR'], ['NTH', 'convoy', 'NOR', 'LON']],
    ];

    /** Orders are province, action, target, and for support and convoy the unit that is helped. */
    private const SCENES = [
        'Standoff' => ['names' => ['LON', 'NTH', 'HAM'], 'units' => ['GB fleet LON', 'DE fleet HAM'], 'orders' => [['LON', 'move', 'NTH'], ['HAM', 'move', 'NTH']]],
        'Supported attack' => ['names' => ['RHI', 'LOW', 'HAM']] + self::ATTACK,
        'Cut support' => [
            'names' => ['RHI', 'LOW', 'HAM', 'BER'],
            'units' => [...self::ATTACK['units'], 'SU army BER'],
            'orders' => [...self::ATTACK['orders'], ['BER', 'move', 'HAM']],
        ],
        'Ring' => ['names' => ['BAV', 'VIE', 'BER'], 'units' => ['IT army BAV', 'DE army VIE', 'SU army BER'], 'orders' => [['BAV', 'move', 'VIE'], ['VIE', 'move', 'BER'], ['BER', 'move', 'BAV']]],
        'Convoy' => ['names' => ['LON', 'NTH', 'NOR']] + self::CONVOY,
        'Broken convoy' => [
            'names' => ['LON', 'NTH', 'NOR', 'HAM', 'DEN'],
            'units' => [...self::CONVOY['units'], 'DE fleet HAM', 'DE fleet DEN'],
            'orders' => [...self::CONVOY['orders'], ['HAM', 'move', 'NTH'], ['DEN', 'support', 'NTH', 'HAM']],
        ],
    ];

    public function __construct(private Resolver $resolver) {}

    /** @return list<array{title: string, names: list<string>, units: list<array>, results: list<array>}> */
    public function all(): array
    {
        return array_map(function (string $title, array $scene) {
            $units = array_map(fn (string $unit) => array_combine(['power', 'type', 'at'], explode(' ', $unit)), $scene['units']);
            $owner = array_column($units, 'power', 'at');
            $orders = array_map(fn (array $o) => array_filter([
                'power' => $owner[$o[0]], 'at' => $o[0], 'action' => $o[1], 'to' => $o[2] ?? null, 'from' => $o[3] ?? null, 'convoy' => $o[1] === 'move' && $o[2] === 'NOR',
            ]), $scene['orders']);
            $state = ['year' => 1939, 'season' => 'spring', 'phase' => 'orders', 'centers' => [], 'units' => $units];

            return ['title' => $title, 'names' => $scene['names'], 'units' => $units, 'results' => $this->resolver->resolve($state, $orders)['results']];
        }, array_keys(self::SCENES), self::SCENES);
    }
}
