<?php

use App\Models\LogWaGateway;
use App\Services\FonnteService;

if (! function_exists('send_wa')) {
    /**
     * Fungsi global untuk mengirim pesan WhatsApp via Fonnte API.
     * Jika gagal terkirim, otomatis dicatat ke tabel log_wa_gateway.
     *
     * @param  string|null  $target   Nomor HP tujuan
     * @param  string       $message  Isi pesan WhatsApp
     * @param  string|null  $source   Opsional: nama controller/fitur pengirim
     * @return array{success: bool, status: bool, data: ?array, response: ?string, error: ?string, log_id: ?int}
     */
    function send_wa(?string $target, string $message, ?string $source = null): array
    {
        return app(FonnteService::class)->sendMessage($target, $message, $source);
    }
}

if (! function_exists('resend_wa')) {
    /**
     * Fungsi global untuk mengirim ulang pesan WA yang gagal dari tabel log_wa_gateway.
     *
     * @param  int|LogWaGateway  $log  ID atau instance model LogWaGateway
     * @return array{success: bool, status: bool, data: ?array, response: ?string, error: ?string, log_id: ?int}
     */
    function resend_wa(int|LogWaGateway $log): array
    {
        $record = $log instanceof LogWaGateway ? $log : LogWaGateway::find($log);

        if (! $record) {
            return [
                'success' => false,
                'status' => false,
                'data' => null,
                'response' => null,
                'error' => 'Data log_wa_gateway tidak ditemukan.',
                'log_id' => is_int($log) ? $log : null,
            ];
        }

        return app(FonnteService::class)->resend($record);
    }
}
