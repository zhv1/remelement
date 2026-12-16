<?php

namespace App\Filament\Resources\Deals\RelationManagers;

use App\Models\DealItem;
use App\Services\DealService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Позиции';

    /**
     * Обновляем таблицу после добавления товаров из модального окна.
     */
    protected function getListeners(): array
    {
        return [
            'deal-items-updated' => '$refresh',
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Наименование')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('bazon_id')
                    ->label('ID Bazon')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('price')
                    ->label('Цена')
                    ->money('RUB', locale: 'ru'),
                TextColumn::make('quantity')
                    ->label('Кол-во'),
                TextColumn::make('subtotal')
                    ->label('Сумма')
                    ->money('RUB', locale: 'ru'),
            ])
            ->paginated(false)
            ->recordActions([
                Action::make('remove')
                    ->label('Удалить')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Удалить позицию?')
                    ->modalDescription('Если сделка в резерве, товар вернётся на склад.')
                    ->action(function (DealItem $record): void {
                        try {
                            app(DealService::class)->removeItem($record);

                            Notification::make()->success()->title('Позиция удалена')->send();
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Не удалось удалить позицию')
                                ->body(collect($e->errors())->flatten()->first())
                                ->send();
                        }
                    }),
            ]);
    }
}
