<?php

namespace App\Filament\Resources\Deals\Pages;

use App\Filament\Resources\Deals\Concerns\InteractsWithDealProductPicker;
use App\Filament\Resources\Deals\DealResource;
use App\Models\Deal;
use App\Services\DealService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

class EditDeal extends EditRecord
{
    use InteractsWithDealProductPicker;

    protected static string $resource = DealResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(DealService::class)->update($record, $data);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reserve')
                ->label('Зарезервировать')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('warning')
                ->visible(fn (Deal $record): bool => $record->status === Deal::STATUS_NEW)
                ->modalHeading('Зарезервировать сделку')
                ->schema([
                    DatePicker::make('reserve_until')
                        ->label('Резерв до')
                        ->default(fn (): Carbon => now()->addDays(Deal::DEFAULT_RESERVE_DAYS))
                        ->minDate(today())
                        ->required(),
                ])
                ->modalSubmitActionLabel('Зарезервировать')
                ->action(function (Deal $record, array $data): void {
                    $this->perform('Сделка зарезервирована', fn () => app(DealService::class)
                        ->reserve($record, Carbon::parse($data['reserve_until'])));
                }),

            Action::make('extendReserve')
                ->label('Продлить резерв')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('warning')
                ->visible(fn (Deal $record): bool => $record->isReserving())
                ->modalHeading('Продлить срок резерва')
                ->schema([
                    DatePicker::make('reserve_until')
                        ->label('Новый срок')
                        ->default(fn (Deal $record): Carbon => $record->reserve_until ?? now()->addDays(Deal::DEFAULT_RESERVE_DAYS))
                        ->minDate(today())
                        ->required(),
                ])
                ->modalSubmitActionLabel('Продлить')
                ->action(function (Deal $record, array $data): void {
                    $this->perform('Срок резерва продлён', fn () => app(DealService::class)
                        ->extendReserve($record, Carbon::parse($data['reserve_until'])));
                }),

            Action::make('payment')
                ->label('Внести оплату')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success')
                ->visible(fn (Deal $record): bool => ! $record->isTerminal())
                ->modalHeading('Внести оплату')
                ->schema([
                    TextInput::make('amount')
                        ->label('Сумма, ₽')
                        ->numeric()
                        ->required()
                        ->minValue(0.01)
                        ->default(fn (Deal $record): float => max(0, (float) $record->balance)),
                    Select::make('method')
                        ->label('Способ оплаты')
                        ->options(Deal::PAYMENT_METHODS)
                        ->default('cash')
                        ->required(),
                    Textarea::make('comment')
                        ->label('Комментарий')
                        ->rows(2),
                ])
                ->modalSubmitActionLabel('Внести')
                ->action(function (Deal $record, array $data): void {
                    $this->perform('Оплата внесена', fn () => app(DealService::class)
                        ->addPayment($record, $data));
                }),

            Action::make('ready')
                ->label('Готов к выдаче')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Deal $record): bool => $record->status === Deal::STATUS_PAID)
                ->requiresConfirmation()
                ->modalHeading('Отметить сделку готовой?')
                ->modalDescription('Сделка полностью оплачена. Подтвердите готовность к выдаче.')
                ->action(function (Deal $record): void {
                    $this->perform('Сделка готова к выдаче', fn () => app(DealService::class)
                        ->changeStatus($record, Deal::STATUS_READY));
                }),

            Action::make('issue')
                ->label('Выдать')
                ->icon(Heroicon::OutlinedTruck)
                ->color('success')
                ->visible(fn (Deal $record): bool => in_array($record->status, Deal::RESERVING_STATUSES, true))
                ->requiresConfirmation()
                ->modalHeading('Выдать сделку?')
                ->modalDescription('Товары будут списаны со склада. Действие необратимо.')
                ->action(function (Deal $record): void {
                    $this->perform('Сделка выдана', fn () => app(DealService::class)->issue($record));
                }),

            Action::make('cancel')
                ->label('Отменить сделку')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn (Deal $record): bool => ! $record->isTerminal())
                ->requiresConfirmation()
                ->modalHeading('Отменить сделку?')
                ->modalDescription('Резерв будет снят со склада. Действие необратимо.')
                ->action(function (Deal $record): void {
                    $this->perform('Сделка отменена', fn () => app(DealService::class)->cancel($record));
                }),

            Action::make('addItem')
                ->label('Добавить товар')
                ->icon(Heroicon::OutlinedPlus)
                ->visible(fn (Deal $record): bool => ! $record->isTerminal())
                ->action(fn () => $this->dispatch('open-modal', id: 'deal-product-picker')),
        ];
    }

    protected function perform(string $success, callable $callback): void
    {
        try {
            $callback();
            $this->record->refresh();
            $this->fillForm();

            Notification::make()
                ->success()
                ->title($success)
                ->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title('Не удалось выполнить действие')
                ->body(collect($e->errors())->flatten()->first())
                ->send();
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->danger()
                ->title('Ошибка')
                ->body($e->getMessage())
                ->send();
        }
    }
}
