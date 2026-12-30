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
        $parts = preg_split('/^## /m', file_get_contents(base_path('../docs/rules.md')));

        return Inertia::render('Rules', ['sections' => array_map(fn (string $part) => [
            'title' => trim(Str::before($part, "\n")),
            'html' => Str::markdown(Str::after($part, "\n")),
        ], array_slice($parts, 1)), 'examples' => $examples->all()]);
    }
}
