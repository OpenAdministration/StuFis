<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * OP#622: instances run the Laravel scheduler from a systemd *user* timer that bin/stufis-setup
 * and bin/stufis-update install via install_scheduler_timer (bin/stufis-common). It is run here
 * with stub `systemctl`/`loginctl` on PATH that only record their calls, and XDG_CONFIG_HOME in a
 * temp dir, so the user systemd of whoever runs the suite is never touched.
 */

/** A temp dir with recording `systemctl`/`loginctl` stubs; $systemctlExit fakes a missing user systemd. */
function schedulerSystemdStub(int $systemctlExit = 0, string $linger = 'yes'): string
{
    $dir = sys_get_temp_dir().'/stufis-systemd-'.uniqid();
    File::ensureDirectoryExists("$dir/bin");
    File::put("$dir/bin/systemctl", "#!/bin/bash\necho \"systemctl \$*\" >> \"$dir/calls.txt\"\nexit $systemctlExit\n");
    File::put("$dir/bin/loginctl", "#!/bin/bash\necho \"loginctl \$*\" >> \"$dir/calls.txt\"\n[ \"\$1\" = show-user ] && echo $linger\nexit 0\n");
    chmod("$dir/bin/systemctl", 0755);
    chmod("$dir/bin/loginctl", 0755);

    return $dir;
}

function runInstallSchedulerTimer(string $stubDir): string
{
    return Process::path(base_path())
        ->env(['PATH' => "$stubDir/bin:".getenv('PATH'), 'XDG_CONFIG_HOME' => "$stubDir/config", 'PHP_VERSION' => '8.4'])
        ->run(['bash', '-c', 'source bin/stufis-common && install_scheduler_timer'])
        ->throw()
        ->errorOutput();
}

it('installs and enables an every-minute timer running schedule:run for this checkout', function (): void {
    $stub = schedulerSystemdStub();

    runInstallSchedulerTimer($stub);

    $units = "$stub/config/systemd/user";
    expect(File::get("$units/stufis-scheduler.service"))
        ->toContain('ExecStart="'.base_path().'/bin/artisan" schedule:run')
        ->toContain('WorkingDirectory='.base_path())
        ->toContain('Environment=PHP_VERSION=8.4')
        ->and(File::get("$units/stufis-scheduler.timer"))
        ->toContain('OnCalendar=minutely')
        ->toContain('WantedBy=timers.target')
        ->and(File::get("$stub/calls.txt"))
        ->toContain('systemctl --user daemon-reload')
        ->toContain('systemctl --user enable --now stufis-scheduler.timer');

    File::deleteDirectory($stub);
});

it('only warns, never fails, when user systemd is not available', function (): void {
    $stub = schedulerSystemdStub(systemctlExit: 1);

    expect(runInstallSchedulerTimer($stub))->toContain('the scheduler is NOT running');

    File::deleteDirectory($stub);
});

it('warns when lingering is off and cannot be enabled', function (): void {
    $stub = schedulerSystemdStub(linger: 'no');
    // enable-linger "succeeds" in the stub, so make it fail to hit the warning
    File::put("$stub/bin/loginctl", "#!/bin/bash\n[ \"\$1\" = show-user ] && { echo no; exit 0; }\nexit 1\n");

    expect(runInstallSchedulerTimer($stub))->toContain('lingering is off');

    File::deleteDirectory($stub);
});

it('is called from both the setup and the update script', function (string $script): void {
    expect(File::get(base_path("bin/$script")))->toContain("\ninstall_scheduler_timer\n");
})->with(['stufis-setup', 'stufis-update']);

it('never starts a scheduled job while the previous run is still going', function (): void {
    $events = collect(resolve(Schedule::class)->events());

    expect($events)->not->toBeEmpty()
        ->and($events->every(fn (Event $event): bool => $event->withoutOverlapping))->toBeTrue();
});
