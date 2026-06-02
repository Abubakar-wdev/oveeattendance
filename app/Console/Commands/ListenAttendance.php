<?php

namespace App\Console\Commands;

use App\Services\ZKTecoService;
use Illuminate\Console\Command;

class ListenAttendance extends Command
{
    protected $signature = 'attendance:listen
                            {--reconnect=5 : Seconds to wait before reconnecting after an error}';

    protected $description = 'Continuously listen for ZKTeco punches and save attendance automatically';

    public function handle(ZKTecoService $zkTecoService): int
    {
        $this->info('Automatic attendance listener started.');
        $this->info('Device: '.config('services.zkteco.ip').':'.config('services.zkteco.port'));
        $this->info('Press Ctrl+C to stop.');
        $this->newLine();

        $zkTecoService->listenForever((int) $this->option('reconnect'));

        return Command::SUCCESS;
    }
}
