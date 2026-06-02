<?php

namespace App\Console\Commands;

use App\Services\ZKTecoService;
use Illuminate\Console\Command;

class SyncRealtimeAttendance extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:sync-realtime {--seconds=55 : Listen window in seconds (5-60)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Listen for realtime attendance punches and persist them';

    /**
     * Execute the console command.
     */
    public function handle(ZKTecoService $zkTecoService): int
    {
        $seconds = (int) $this->option('seconds');
        $seconds = max(5, min(60, $seconds));

        $this->info("Starting realtime attendance listener for {$seconds}s...");

        $result = $zkTecoService->syncRealtime($seconds);

        $captured = (int) ($result['captured_count'] ?? 0);
        $synced = (int) ($result['synced_count'] ?? 0);

        $this->info("Realtime listener finished. Captured: {$captured}, Synced: {$synced}");

        return Command::SUCCESS;
    }
}
