<?php

namespace App\Http\Controllers;

use App\Services\Examples;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RulesController extends Controller
{
    /** Players read the same file the code cites, one block per "## 1. Goal" heading. */
    public function __invoke(Examples $examples): Response
    {
        $rules = file_get_contents(base_path('../docs/rules.md'));
        // An example with a picture has its words under it, and not in the table once more.
        $scenes = array_map(function (array $scene) use (&$rules) {
            preg_match('/^\| \d+\. '.preg_quote($scene['title'], '/').' \| (.+?) \| (.+?) \|\n/m', $rules, $row);
            $rules = str_replace($row[0], '', $rules);

            return $scene + ['orders' => $row[1], 'result' => $row[2]];
        }, $examples->all());
        $parts = preg_split('/^## /m', $rules);

        return Inertia::render('Rules', ['sections' => array_map(fn (string $part) => [
            'title' => trim(Str::before($part, "\n")),
            'html' => Str::markdown(Str::after($part, "\n")),
        ], array_slice($parts, 1)), 'examples' => $scenes]);
    }
}
