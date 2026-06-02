<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Rats\Zkteco\Lib\Helper\Util;

class ProbeZKTecoConnection extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zk:probe';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Low-level ZKTeco UDP probe to verify protocol compatibility';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $ip = (string) config('services.zkteco.ip');
        $port = (int) config('services.zkteco.port');
        $timeoutMs = max(1000, (int) config('services.zkteco.timeout', 10000));

        $this->info('Running low-level ZKTeco UDP probe...');
        $this->line('IP: ' . $ip);
        $this->line('Port: ' . $port);
        $this->line('Timeout: ' . $timeoutMs . 'ms');

        $sock = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if ($sock === false) {
            $this->error('Failed to create UDP socket. Check PHP sockets extension.');
            return Command::FAILURE;
        }

        $sec = intdiv($timeoutMs, 1000);
        $usec = ($timeoutMs % 1000) * 1000;
        @socket_set_option($sock, SOL_SOCKET, SO_RCVTIMEO, ['sec' => $sec, 'usec' => $usec]);

        // Same initial connect packet used by rats/zkteco Connect helper.
        $packet = Util::createHeader(Util::CMD_CONNECT, 0, 0, -1 + Util::USHRT_MAX, '');
        @socket_sendto($sock, $packet, strlen($packet), 0, $ip, $port);

        $response = '';
        $from = $ip;
        $fromPort = $port;
        $recv = @socket_recvfrom($sock, $response, 1024, 0, $from, $fromPort);
        @socket_close($sock);

        if ($recv === false || $recv === 0 || strlen($response) < 8) {
            $this->error('No valid UDP response from device.');
            $this->line('Interpretation: protocol not enabled, wrong comm settings, or firmware incompatibility.');
            return Command::FAILURE;
        }

        $u = unpack('H2h1/H2h2/H2h3/H2h4/H2h5/H2h6/H2h7/H2h8', substr($response, 0, 8));
        $command = hexdec($u['h2'] . $u['h1']);
        $session = hexdec($u['h6'] . $u['h5']);
        $replyId = hexdec($u['h8'] . $u['h7']);

        $this->info('Device responded to UDP probe.');
        $this->line('Bytes received: ' . strlen($response));
        $this->line('ACK command: ' . $command . ' (' . $this->commandLabel($command) . ')');
        $this->line('Session ID: ' . $session);
        $this->line('Reply ID: ' . $replyId);
        $this->line('Raw header: ' . strtoupper(bin2hex(substr($response, 0, 8))));

        if ($command === Util::CMD_ACK_UNAUTH) {
            $this->warn('Device replied UNAUTH. Set device Comm Password/Key to 0 or disable it.');
            return Command::FAILURE;
        }

        if ($command === Util::CMD_ACK_OK || $command === Util::CMD_ACK_DATA) {
            $this->info('Protocol handshake is compatible with this backend.');
            return Command::SUCCESS;
        }

        $this->warn('Unexpected ACK. Device may be reachable but protocol/firmware behavior differs.');
        return Command::FAILURE;
    }

    private function commandLabel(int $command): string
    {
        return match ($command) {
            Util::CMD_ACK_OK => 'ACK_OK',
            Util::CMD_ACK_ERROR => 'ACK_ERROR',
            Util::CMD_ACK_DATA => 'ACK_DATA',
            Util::CMD_ACK_UNAUTH => 'ACK_UNAUTH',
            default => 'UNKNOWN',
        };
    }
}
