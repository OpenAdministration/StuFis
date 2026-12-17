<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Run every minute by the systemd user timer bin/stufis-setup / bin/stufis-update install (OP#622),
 * so a new schedule only needs a line here. schedule:run's status line per run (DONE/FAIL per
 * job) goes to the user journal; the jobs' own output is discarded, so each job logs what matters
 * (failures above all) to storage/logs itself.
 * withoutOverlapping() keeps a slow run from being started a second time.
 */

// Activate approved amendments whose activation_date has arrived — see
// App\Console\Commands\stufis\ApplyDueAmendments.
Schedule::command('stufis:apply-due-amendments')->dailyAt('00:01')->withoutOverlapping();
