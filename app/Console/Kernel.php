<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use App\Services\SettingsManager;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        if (app()->environment('testing')) {
            return;
        }

        // Schedule database backup if enabled in settings
        try {
            $settings = new SettingsManager();
            if ($settings->get('backup.enabled', false)) {
                $format = $settings->get('backup.format', 'zip');
                $command = 'db:backup --format=' . ($format === 'zip' ? 'zip' : 'sql');

                foreach (['06:00', '12:00', '17:00'] as $time) {
                    $schedule->command($command)
                        ->dailyAt($time)
                        ->timezone('Asia/Jakarta')
                        ->withoutOverlapping()
                        ->appendOutputTo(storage_path('logs/database-backup.log'));
                }
            }
        } catch (\Throwable $e) {
            \Log::error('Gagal mendaftarkan jadwal backup database otomatis.', [
                'exception' => $e,
            ]);
        }

        $schedule->command('sso:prune-expired-tickets')
            ->dailyAt('03:20')
            ->withoutOverlapping();

        $schedule->command('sso:integration-status')
            ->dailyAt('03:30')
            ->withoutOverlapping();

        // Guru yang belum diinput absensinya oleh Guru Piket setelah pukul 16.00 dicatat Tanpa Keterangan.
        $schedule->command('absensi-guru:tandai-belum-diinput')
            ->dailyAt('16:00')
            ->withoutOverlapping();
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
