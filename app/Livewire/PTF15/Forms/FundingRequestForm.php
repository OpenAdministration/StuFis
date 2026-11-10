<?php

namespace App\Livewire\PTF15\Forms;

use App\Models\Legacy\Project;
use App\Models\PtfProject\Application;
use Livewire\Form;

class FundingRequestForm extends Form
{
    public Project $project;

    public $funding_total = '';

    // vorkasse?

    public function store(): void
    {
        $this->validate();

        Application::create($this->all());
    }
}
