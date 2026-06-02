<?php

namespace App\Console\Commands;

use App\Services\ZKTecoService;
use Illuminate\Console\Command;

class TestZKTecoConnection extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zk:test-connection';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Test connection to the configured ZKTeco device';

    /**
     * Execute the console command.
     */
    public function handle(ZKTecoService $zkTecoService): int
    {
        $diagnosis = $zkTecoService->diagnoseConnection();

        $this->info('Testing ZKTeco connection...');
        $this->line("IP: {$diagnosis['ip']}");
        $this->line("Port: {$diagnosis['port']}");
        $this->line("Protocol: {$diagnosis['protocol']}");
        $this->line("Comm key: {$diagnosis['comm_key']}");
        $this->line('Ping: '.($diagnosis['ping_ok'] ? 'OK' : 'FAIL'));
        $this->line('Port 4370: '.($diagnosis['port_open'] ? 'open' : 'closed'));
        $this->line("Handshake reply ({$diagnosis['protocol']}): {$diagnosis['handshake_bytes']} bytes");
        if (isset($diagnosis['handshake_tcp_bytes'], $diagnosis['handshake_udp_bytes'])) {
            $this->line("Handshake TCP: {$diagnosis['handshake_tcp_bytes']} bytes, UDP: {$diagnosis['handshake_udp_bytes']} bytes");
        }

        if ($diagnosis['connected']) {
            $this->info('Connection successful. The device is reachable.');

            return Command::SUCCESS;
        }

        $this->newLine();
        $this->error($diagnosis['error'] ?? 'Connection failed.');

        foreach ($diagnosis['hints'] as $hint) {
            $this->line("  • {$hint}");
        }

        return Command::FAILURE;
    }
}
