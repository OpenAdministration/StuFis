<?php

namespace App\Http\Controllers;

use App\Services\Auth\AuthService;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class Dev extends Controller
{
    public function groups(): Factory|View
    {
        $groupsRaw = \App::get(AuthService::class)->userGroupsRaw();
        $groupMapping = \App::get(AuthService::class)->groupMapping();
        $groups = \Auth::user()?->getGroups();

        return view('components.dump', ['dump' => [
            'groups-raw' => $groupsRaw,
            'groupMapping' => $groupMapping,
            'groups' => $groups,
        ]]);
    }

    public function markdown()
    {
        return view('debug.markdown')->layout('layout.app');
    }

    public function fontWeight(): Factory|View
    {
        return view('debug.font-weight', ['text' => 'Sphinx of black quartz, judge my vow.']);
    }

    public function showMiddleware(): Factory|View
    {
        $route = request()->route();
        $middlewares = $route->gatherMiddleware();

        return view('components.dump', ['dump' => [$middlewares]]);
    }
}
