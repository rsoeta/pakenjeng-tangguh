<?php

namespace App\Libraries;

use Config\Services;

class WaService
{
    protected $alatwaApiKey;
    protected $alatwaDevice;
    protected $alatwaSender;
    protected $fonnteToken;
    protected $timeout = 15;

    // tambahkan ini
    protected $httpTimeout = 15;

    public function __construct(array $config = [])
    {
        if (isset($config['timeout'])) {
            $this->timeout = max(3, min(60, (int) $config['timeout']));
        }

        $model = new \App\Models\Dtsen\WaConfigModel();
        $cfg   = $model->find(1);

        $this->alatwaApiKey = $cfg['api_key'] ?? ($config['alatwa_api_key'] ?? null);
        $this->alatwaDevice = $cfg['device'] ?? ($config['alatwa_device'] ?? null);
        $this->alatwaSender = $cfg['sender'] ?? ($config['alatwa_sender'] ?? null);

        // Prioritas token Fonnte: database -> $config -> .env (fonnte.token)
        $dbToken     = trim((string) ($cfg['fonnte_token'] ?? ''));
        $cfgToken    = trim((string) ($config['fonnte_token'] ?? ''));
        $envToken    = trim((string) (env('fonnte.token') ?: getenv('fonnte.token') ?: ''));
        $this->fonnteToken = $dbToken !== '' ? $dbToken : ($cfgToken !== '' ? $cfgToken : $envToken);

        // normalisasi
        $this->alatwaApiKey = trim((string) ($this->alatwaApiKey ?? ''));
        $this->alatwaDevice = trim((string) ($this->alatwaDevice ?? ''));
        $this->alatwaSender = trim((string) ($this->alatwaSender ?? ''));
    }

    public function sendText(string $number, string $message): array
    {
        return $this->sendViaFonnte($number, $message);
    }

    protected function sendViaAlatwa(string $number, string $message): array
    {
        $url = 'https://api.alatwa.com/send/text';

        $payload = [
            'api_key' => $this->alatwaApiKey,
            'device'  => $this->alatwaDevice,
            'sender'  => $this->alatwaSender,
            'number'  => $number,
            'message' => $message
        ];

        try {
            $client = \Config\Services::curlrequest(['timeout' => $this->timeout]);
            $res = $client->post($url, [
                'json' => $payload,
                'headers' => ['Content-Type' => 'application/json']
            ]);

            $body = json_decode($res->getBody(), true);

            if (($res->getStatusCode() === 200) && isset($body['status']) && $body['status'] === 'success') {
                return ['status' => true, 'response' => $body];
            }

            return ['status' => false, 'response' => $body];
        } catch (\Throwable $e) {
            return ['status' => false, 'error' => $e->getMessage()];
        }
    }

    protected function sendViaFonnte(string $number, string $message): array
    {
        $token = $this->fonnteToken;

        if (!$token) {
            return [
                'status' => false,
                'provider' => 'fonnte',
                'error' => 'Token Fonnte tidak ditemukan'
            ];
        }

        $url    = 'https://api.fonnte.com/send';
        $target = $this->normalizeNumber($number);

        $client = Services::curlrequest([
            'timeout' => $this->timeout,
        ]);

        try {
            $response = $client->post($url, [
                'headers' => [
                    'Authorization' => $token
                ],
                'form_params' => [
                    'target'  => $target,
                    'message' => $message
                ]
            ]);

            $json = json_decode($response->getBody(), true);

            if (isset($json['status']) && $json['status'] === true) {
                return [
                    'status' => true,
                    'provider' => 'fonnte',
                    'response' => $json
                ];
            }

            return [
                'status' => false,
                'provider' => 'fonnte',
                'error' => $json
            ];
        } catch (\Throwable $e) {
            return [
                'status' => false,
                'provider' => 'fonnte',
                'exception' => $e->getMessage()
            ];
        }
    }

    public function normalizeNumber(string $n): string
    {
        $n = trim($n);
        if ($n === '') {
            return '';
        }

        // Pertahankan JID grup WhatsApp (mis. 120363xxxx@g.us)
        if (str_contains($n, '@')) {
            return $n;
        }

        $digits = preg_replace('/\D+/', '', $n) ?? '';
        if ($digits === '') {
            return '';
        }

        // 0812xxxx → 62812xxxx
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        // 812xxxx → 62812xxxx
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }
}
