<?php

namespace App\Console\Commands;

use App\Models\LogWaGateway;
use App\Services\FonnteService;
use Illuminate\Console\Command;

class ResendFailedWaCommand extends Command
{
    protected $signature = 'wa:resend-failed
                            {--id= : Kirim ulang 1 log berdasarkan ID}
                            {--max-retry= : Batas maksimal retry_count yang akan dikirim ulang}';

    protected $description = 'Mengirim ulang pesan WhatsApp yang gagal terkirim di tabel log_wa_gateway';

    public function handle(FonnteService $fonnteService): int
    {
        $id = $this->option('id');

        if ($id !== null && $id !== '') {
            $log = LogWaGateway::find($id);

            if (! $log) {
                $this->error("Log WA dengan ID {$id} tidak ditemukan.");
                return self::FAILURE;
            }

            $result = $fonnteService->resend($log);

            if ($result['success']) {
                $this->info("Pesan WA #{$log->id} ke {$log->target} berhasil dikirim ulang.");
                return self::SUCCESS;
            }

            $this->error("Pesan WA #{$log->id} ke {$log->target} masih gagal: " . ($result['error'] ?? 'Unknown error'));
            return self::FAILURE;
        }

        $maxRetryOption = $this->option('max-retry');
        $maxRetry = ($maxRetryOption !== null && $maxRetryOption !== '') ? (int) $maxRetryOption : null;

        $summary = $fonnteService->resendAllFailed($maxRetry);

        $this->info("Total diproses: {$summary['total']} | Berhasil: {$summary['sent']} | Gagal: {$summary['failed']}");

        return self::SUCCESS;
    }
}
