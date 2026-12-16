<?php

namespace App\Filament\Resources\Deals\RelationManagers;

use App\Models\Deal;
use App\Models\DealPayment;
use App\Services\DealService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Платежи';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('paid_at')
                    ->label('Дата')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Сумма')
                    ->money('RUB', locale: 'ru'),
                TextColumn::make('method')
                    ->label('Способ')
                    ->formatStateUsing(fn (string $state): string => Deal::PAYMENT_METHODS[$state] ?? $state),
                TextColumn::make('comment')
                    ->label('Комментарий')
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('user.name')
                    ->label('Сотрудник')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('paid_at', 'desc')
            ->paginated(false)
            ->recordActions([
                Action::make('remove')
                    ->label('Отменить платёж')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Отменить платёж?')
                    ->modalDescription('Сумма будет исключена из оплат по сделке.')
                    ->action(function (DealPayment $record): void {
                        try {
                            app(DealService::class)->removePayment($record);

                            Notification::make()->success()->title('Платёж отменён')->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Не удалось отменить платёж')
                                ->body(collect($e->errors())->flatten()->first())
                                ->send();
                        }
                    }),
            ]);
    }
}
