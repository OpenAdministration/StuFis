<?php

namespace App\Livewire;

use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Session;
use Livewire\Component;

class Message extends Component
{
    public function render(): Factory|View
    {
        return view('livewire.message');
    }

    public function closeNotification(): void
    {
        Session::forget('message');
    }
}
