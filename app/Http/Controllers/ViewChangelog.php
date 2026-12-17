<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class ViewChangelog extends Controller
{
    public function __invoke(): Factory|View
    {
        $changelog = file_get_contents(base_path('docs/feature-changelog.md'));

        return view('changelog', ['changelogs' => $changelog]);
    }
}
