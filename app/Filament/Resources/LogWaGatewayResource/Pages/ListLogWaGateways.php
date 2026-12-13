<?php

namespace App\Filament\Resources\LogWaGatewayResource\Pages;

use App\Filament\Resources\LogWaGatewayResource;
use App\Models\LogWaGateway;
use App\Services\FonnteService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListLogWaGateways extends ListRecords
{
    protected static string $resource = LogWaGatewayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('resend_all_failed')
                ->label('Kirim Ulang Semua Gagal')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->visible(fn (): bool => LogWaGateway::failed()->exists())
                ->requiresConfirmation()
                ->modalHeading('Kirim Ulang Semua Pesan Gagal')
                ->modalDescription('Semua pesan WhatsApp dengan status Gagal akan dicoba dikirim ulang sekarang.')
                ->action(function (): void {
                    $summary = app(FonnteService::class)->resendAllFailed();

                    Notification::make()
                        ->title('Kirim ulang massal selesai')
                        ->body("Total: {$summary['total']} | Berhasil: {$summary['sent']} | Gagal: {$summary['failed']}")
                        ->color($summary['failed'] > 0 ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }
}
