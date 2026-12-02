<?php
require_once __DIR__ . '/../config/env.php';

class Rcon {
    
    private $socket;
    private int $requestId = 0;

    public function __construct(string $host, int $port, string $password, int $timeout = 3) {
        $this->socket = @fsockopen($host, $port, $errno, $errstr, $timeout);

        if (!$this->socket) {
            throw new RuntimeException("RCON Connection failed");
        }

        stream_set_timeout($this->socket, $timeout);
        $this->login($password);
    }

    private function login(string $password): void {
        $this->sendPacket(3, $password);
        $response = $this->readPacket();

        if ($response['id'] === -1) {
            throw new RuntimeException("RCON Auth failed");
        }
    }

    private function sendPacket(int $type, string $body): void {
        $this->requestId++;
        $data = pack("VV", $this->requestId, $type) . $body . "\x00\x00";
        $packet = pack("V", strlen($data)) . $data;
        fwrite($this->socket, $packet);
    }

    private function readPacket(): ?array {
        $sizeData = fread($this->socket, 4);
        if (!$sizeData) {
            return null;
        }

        $size = unpack("V1size", $sizeData)['size'];
        $packet = fread($this->socket, $size);
        $data = unpack("Vid/Vtype/a*body", $packet);

        return [
            'id' => $data['id'],
            'type' => $data['type'],
            'body' => trim($data['body'])
        ];
    }

    public function command(string $cmd): ?string {
        $this->sendPacket(2, $cmd);
        $response = $this->readPacket();
        return $response['body'] ?? null;
    }

    public function __destruct() {
        if ($this->socket) {
            fclose($this->socket);
        }
    }
}