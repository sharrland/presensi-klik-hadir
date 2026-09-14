<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Marks every active karyawan who never clocked in the day before
        // (and isn't covered by an approved izin/sakit/cuti) as "Alpha".
        // Runs hourly rather than once at 00:10: the command itself skips
        // any karyawan whose shift window hasn't closed yet (see
        // TandaiAlpha), and buffer/toleransi is configurable per shift up
        // to a couple of hours - so it needs to be retried until that
        // window closes. (Note: shifts can no longer cross midnight - that
        // feature was intentionally removed, see the drop_lintas_hari
        // migration and ShiftController's jam_pulang > jam_masuk
        // validation - so this is purely about same-day buffer/toleransi
        // windows, not overnight shifts.)
        // Note: this only fires if the Laravel scheduler is actually
        // running (e.g. a cron entry calling `php artisan schedule:run`
        // every minute). App\Http\Middleware\TandaiAlphaOtomatis runs the
        // exact same logic as a cron-independent fallback from ordinary web
        // requests, so karyawan who never presensi still end up marked
        // "Tidak Presensi" even on hosting without that cron entry set up.
        $schedule->command('presensi:tandai-alpha')->hourly();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}