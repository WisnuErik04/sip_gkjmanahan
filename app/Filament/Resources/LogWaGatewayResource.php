<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LogWaGatewayResource\Pages;
use App\Models\LogWaGateway;
use App\Services\FonnteService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class LogWaGatewayResource extends Resource
{
    protected static ?string $model = LogWaGateway::class;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-ellipsis';

    protected static ?string $navigationGroup = 'Pengaturan';

    protected static ?string $navigationLabel = 'Log WA Gateway';

    protected static ?string $pluralLabel = 'Log WA Gateway';

    protected static ?string $modelLabel = 'Log WA Gateway';

    protected static ?int $navigationSort = 99;

    public static function getNavigationBadge(): ?string
    {
        $failedCount = LogWaGateway::failed()->count();

        return $failedCount > 0 ? (string) $failedCount : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\TextInput::make('target')
                    ->label('Nomor Tujuan')
                    ->disabled(),
                Forms\Components\TextInput::make('status')
                    ->label('Status')
                    ->disabled(),
                Forms\Components\TextInput::make('source')
                    ->label('Sumber')
                    ->disabled(),
                Forms\Components\TextInput::make('retry_count')
                    ->label('Jumlah Percobaan Ulang')
                    ->disabled(),
                Forms\Components\Textarea::make('message')
                    ->label('Isi Pesan')
                    ->rows(6)
                    ->columnSpanFull()
                    ->disabled(),
                Forms\Components\Textarea::make('error_message')
                    ->label('Pesan Error')
                    ->rows(3)
                    ->columnSpanFull()
                    ->disabled(),
                Forms\Components\Textarea::make('response')
                    ->label('Response API')
                    ->rows(4)
                    ->columnSpanFull()
                    ->disabled(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('target')
                    ->label('Nomor Tujuan')
                    ->searchable()
                    ->copyable(),
                Tables\Columns\TextColumn::make('message')
                    ->label('Pesan')
                    ->limit(50)
                    ->wrap()
                    ->searchable(),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        LogWaGateway::STATUS_SENT => 'success',
                        LogWaGateway::STATUS_FAILED => 'danger',
                        default => 'gray',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        LogWaGateway::STATUS_SENT => 'Terkirim',
                        LogWaGateway::STATUS_FAILED => 'Gagal',
                        default => $state,
                    }),
                Tables\Columns\TextColumn::make('error_message')
                    ->label('Alasan Gagal')
                    ->limit(40)
                    ->wrap()
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('source')
                    ->label('Sumber')
                    ->placeholder('-')
                    ->toggleable(),
                Tables\Columns\TextColumn::make('retry_count')
                    ->label('Retry')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('last_retry_at')
                    ->label('Terakhir Dicoba')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('sent_at')
                    ->label('Waktu Terkirim')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        LogWaGateway::STATUS_FAILED => 'Gagal',
                        LogWaGateway::STATUS_SENT => 'Terkirim',
                    ])
                    ->default(LogWaGateway::STATUS_FAILED),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->label('Detail'),
                Tables\Actions\Action::make('resend')
                    ->label('Kirim Ulang')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn (LogWaGateway $record): bool => $record->isFailed())
                    ->requiresConfirmation()
                    ->modalHeading('Kirim Ulang Pesan WA')
                    ->modalDescription(fn (LogWaGateway $record): string => "Kirim ulang pesan WhatsApp ke nomor {$record->target}?")
                    ->action(function (LogWaGateway $record): void {
                        $result = resend_wa($record);

                        if ($result['success']) {
                            Notification::make()
                                ->title('Pesan WA berhasil dikirim ulang')
                                ->body("Pesan ke {$record->target} telah terkirim.")
                                ->success()
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Gagal mengirim ulang pesan WA')
                                ->body($result['error'] ?? 'Terjadi kesalahan saat mengirim pesan.')
                                ->danger()
                                ->send();
                        }
                    }),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('resend_selected')
                    ->label('Kirim Ulang Terpilih')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->action(function (Collection $records): void {
                        $service = app(FonnteService::class);
                        $sent = 0;
                        $failed = 0;

                        foreach ($records as $record) {
                            if (! $record instanceof LogWaGateway || ! $record->isFailed()) {
                                continue;
                            }

                            $result = $service->resend($record);
                            $result['success'] ? $sent++ : $failed++;
                        }

                        Notification::make()
                            ->title('Proses kirim ulang selesai')
                            ->body("Berhasil: {$sent}, Gagal: {$failed}")
                            ->color($failed > 0 ? 'warning' : 'success')
                            ->send();
                    })
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListLogWaGateways::route('/'),
        ];
    }
}
