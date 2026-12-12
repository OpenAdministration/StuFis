<?php

namespace App\Console\Commands\stufis;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Gives debug info for health')]
#[Signature('stufis:health {--json}')]
class StuFisHealth extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $output = collect([
            'version' => config('stufis.version', ''),
            'database-prefix' => \DB::connection()->getConfig('prefix'),
        ]);
        if ($this->option('json')) {
            $this->output->writeln(json_encode($output, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        } else {
            $tableOutput = [];
            foreach ($output as $key => $value) {
                $tableOutput[] = [$key, $value];
            }
            $this->output->table(['Name', 'Value'], $tableOutput);
        }
    }

    public function gatherHsData() {}
}
