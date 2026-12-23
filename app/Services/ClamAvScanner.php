<?php

namespace App\Services;

use App\Contracts\MalwareScanner;
use RuntimeException;

/**
 * Scans content with a clamd daemon using the INSTREAM protocol.
 */
class ClamAvScanner implements MalwareScanner
{
    private const CHUNK_BYTES = 65536;

    public function __construct(
        private readonly string $host,
        private readonly int $port = 3310,
        private readonly int $timeoutSeconds = 30,
    ) {}

    public function isClean(string $bytes): bool
    {
        $socket = @stream_socket_client("tcp://{$this->host}:{$this->port}", $errno, $error, 5);
        if ($socket === false) {
            throw new RuntimeException("Malware scanner is unreachable: {$error}");
        }

        try {
            stream_set_timeout($socket, $this->timeoutSeconds);
            $this->write($socket, "zINSTREAM\0");
            foreach (str_split($bytes, self::CHUNK_BYTES) as $chunk) {
                $this->write($socket, pack('N', strlen($chunk)).$chunk);
            }
            $this->write($socket, pack('N', 0));

            $reply = trim((string) stream_get_contents($socket));
        } finally {
            fclose($socket);
        }

        if ($reply === 'stream: OK') {
            return true;
        }

        if (str_ends_with($reply, ' FOUND')) {
            return false;
        }

        throw new RuntimeException('Malware scan did not complete: '.($reply !== '' ? $reply : 'no reply'));
    }

    /**
     * @param  resource  $socket
     */
    private function write($socket, string $data): void
    {
        while ($data !== '') {
            $written = @fwrite($socket, $data);
            if ($written === false || $written === 0) {
                throw new RuntimeException('Malware scanner closed the connection.');
            }
            $data = substr($data, $written);
        }
    }
}
