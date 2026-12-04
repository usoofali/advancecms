<?php

namespace App\Console\Commands;

use App\Models\StaffAttendance;
use Illuminate\Console\Command;

class PurgeStaffAttendancePhotosCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'staff-attendance:purge-photos {--months=1 : Clear check-in selfie photos older than this many calendar months}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Purge archived Base64 selfie snapshots from older staff attendance records while keeping contact counts intact';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $months = max(1, (int) $this->option('months'));
        $cutoff = now()->startOfMonth()->subMonths($months - 1)->toDateString();

        $cleared = StaffAttendance::query()
            ->whereNotNull('photo_base64')
            ->whereDate('date', '<', $cutoff)
            ->update([
                'photo_base64' => null,
                'photo_purged_at' => now(),
            ]);

        $this->info("Cleared {$cleared} staff attendance selfie photo(s) recorded before {$cutoff}.");

        return self::SUCCESS;
    }
}
