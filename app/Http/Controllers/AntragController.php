<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class AntragController extends Controller
{
    public function index(int $site = 1): Factory|View
    {
        return view("antrag.$site");
    }
}
