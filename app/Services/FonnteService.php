<?php

namespace App\Services;

use App\Models\LogWaGateway;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FonnteService
{
    protected ?string $token;
    protected string $endpoint = 'https://api.fonnte.com/send';

    public function __construct(?string $token = null)
    {
        $this->token = $token ?? config('services.fonnte.token');
    }

    /**
     * Kirim pesan WhatsApp melalui Fonnte API.
     * Jika gagal, otomatis dicatat ke tabel log_wa_gateway (jika $logOnFailure = true).
     */
    public function sendMessage(
        ?string $target,
        string $message,
        ?string $source = null,
        bool $logOnFailure = true
    ): array {
        $target = trim((string) $target);

        if ($target === '') {
            return $this->handleFailure(
                target: '',
                message: $message,
                responseBody: null,
                errorMessage: 'Nomor tujuan (target) kosong.',
                source: $source,
                logOnFailure: $logOnFailure
            );
        }

        if (empty($this->token)) {
            return $this->handleFailure(
                target: $target,
                message: $message,
                responseBody: null,
                errorMessage: 'FONNTE_TOKEN belum dikonfigurasi.',
                source: $source,
                logOnFailure: $logOnFailure
            );
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'Authorization' => $this->token,
                ])
                ->post($this->endpoint, [
                    'target' => $target,
                    'message' => $message,
                ]);

            $body = $response->body();
            $data = $response->json();
            $isSuccess = $response->successful() && is_array($data) && (($data['status'] ?? false) === true);

            if ($isSuccess) {
                return [
                    'success' => true,
                    'status' => true,
                    'data' => $data,
                    'response' => $body,
                    'error' => null,
                    'log_id' => null,
                ];
            }

            $errorMessage = is_array($data)
                ? ($data['reason'] ?? $data['detail'] ?? $data['message'] ?? ('HTTP ' . $response->status()))
                : ('HTTP ' . $response->status() . ': ' . mb_substr($body, 0, 255));

            return $this->handleFailure(
                target: $target,
                message: $message,
                responseBody: $body,
                errorMessage: (string) $errorMessage,
                source: $source,
                logOnFailure: $logOnFailure,
                data: is_array($data) ? $data : null
            );
        } catch (Throwable $e) {
            return $this->handleFailure(
                target: $target,
                message: $message,
                responseBody: null,
                errorMessage: $e->getMessage(),
                source: $source,
                logOnFailure: $logOnFailure
            );
        }
    }

    /**
     * Kirim ulang pesan WhatsApp dari record log_wa_gateway.
     */
    public function resend(LogWaGateway $log): array
    {
        $result = $this->sendMessage(
            target: $log->target,
            message: $log->message,
            source: $log->source,
            logOnFailure: false
        );

        $log->retry_count = ($log->retry_count ?? 0) + 1;
        $log->last_retry_at = now();
        $log->response = $result['response'] ?? null;

        if ($result['success']) {
            $log->status = LogWaGateway::STATUS_SENT;
            $log->error_message = null;
            $log->sent_at = now();
        } else {
            $log->status = LogWaGateway::STATUS_FAILED;
            $log->error_message = $result['error'] ?? 'Gagal mengirim ulang pesan WA.';
        }

        $log->save();

        $result['log_id'] = $log->id;

        return $result;
    }

    /**
     * Kirim ulang semua pesan WA yang berstatus failed.
     */
    public function resendAllFailed(?int $maxRetries = null): array
    {
        $query = LogWaGateway::failed()->orderBy('id');

        if ($maxRetries !== null) {
            $query->where('retry_count', '<', $maxRetries);
        }

        $logs = $query->get();

        $sent = 0;
        $failed = 0;

        foreach ($logs as $log) {
            $result = $this->resend($log);
            if ($result['success']) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return [
            'total' => $logs->count(),
            'sent' => $sent,
            'failed' => $failed,
        ];
    }

    protected function handleFailure(
        string $target,
        string $message,
        ?string $responseBody,
        string $errorMessage,
        ?string $source,
        bool $logOnFailure,
        ?array $data = null
    ): array {
        $logId = null;

        if ($logOnFailure) {
            try {
                $log = LogWaGateway::create([
                    'target' => $target,
                    'message' => $message,
                    'status' => LogWaGateway::STATUS_FAILED,
                    'response' => $responseBody,
                    'error_message' => $errorMessage,
                    'retry_count' => 0,
                    'source' => $source,
                ]);
                $logId = $log->id;
            } catch (Throwable $dbException) {
                Log::error('Gagal menyimpan log_wa_gateway: ' . $dbException->getMessage(), [
                    'target' => $target,
                    'error' => $errorMessage,
                    'source' => $source,
                ]);
            }
        }

        return [
            'success' => false,
            'status' => false,
            'data' => $data,
            'response' => $responseBody,
            'error' => $errorMessage,
            'log_id' => $logId,
        ];
    }
}
