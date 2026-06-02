<?php

namespace App\Console\Commands;

use App\Services\ZKTecoService;
use Illuminate\Console\Command;

class SyncAttendance extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sync attendance from ZKTeco biometric machine';

    /**
     * Execute the console command.
     */
    public function handle(ZKTecoService $zkTecoService)
    {
        $this->info('Starting attendance sync...');

        $count = $zkTecoService->syncToday();

        $this->info("Synced $count attendance record(s) for today");

        return Command::SUCCESS;
    }
}
