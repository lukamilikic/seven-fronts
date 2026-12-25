<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/** Calls the Blood resolver. Its JSON format is in resolver/README.md. */
class Resolver
{
    private ?array $map = null;

    public function map(): array
    {
        return $this->map ??= json_decode(file_get_contents(config('game.map')), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{state: array, results: array}
     *
     * @throws RuntimeException when the resolver fails, so the caller's transaction rolls back
     */
    public function resolve(array $state, array $orders): array
    {
        $state['centers'] = (object) $state['centers']; // PHP would write an empty map as []
        $input = json_encode(['map' => $this->map(), 'state' => $state, 'orders' => $orders], JSON_THROW_ON_ERROR);

        $run = Process::timeout(10)->input($input)->run([config('game.resolver')]);
        if ($run->failed()) {
            throw new RuntimeException("Resolver exited with {$run->exitCode()}: ".trim($run->errorOutput()));
        }

        $output = json_decode($run->output(), true, flags: JSON_THROW_ON_ERROR);
        if (! isset($output['state']['phase'], $output['results'])) {
            throw new RuntimeException('Resolver returned an unexpected document');
        }

        return $output;
    }
}
