<?php

namespace App\Filament\Resources\Deals\Tables;

use App\Models\Deal;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DealsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label('Номер/дата')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->description(fn (Deal $record): string => $record->created_at?->format('d.m.y') ?? ''),
                TextColumn::make('client_name')
                    ->label('Клиент')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Deal $record): ?string => $record->client_phone),
                TextColumn::make('storage')
                    ->label('Склад выдачи')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('delivery_comment')
                    ->label('Комментарий к доставке')
                    ->limit(30)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total')
                    ->label('Сумма')
                    ->money('RUB', locale: 'ru')
                    ->sortable()
                    ->description(fn (Deal $record): ?string => $record->payment_state === Deal::PAYMENT_UNPAID
                        ? null
                        : $record->payment_state_label),
                TextColumn::make('status')
                    ->label('Статус')
                    ->badge()
                    ->formatStateUsing(fn (Deal $record): string => $record->status_label)
                    ->color(fn (Deal $record): string => match (true) {
                        $record->is_overdue => 'danger',
                        $record->status === Deal::STATUS_NEW => 'info',
                        $record->status === Deal::STATUS_RESERVED => 'warning',
                        $record->status === Deal::STATUS_PAID,
                        $record->status === Deal::STATUS_READY => 'success',
                        $record->status === Deal::STATUS_ISSUED => 'gray',
                        default => 'danger',
                    })
                    ->description(fn (Deal $record): ?string => $record->status === Deal::STATUS_RESERVED && $record->reserve_until
                        ? 'до '.$record->reserve_until->format('d.m')
                        : null)
                    ->sortable(),
                TextColumn::make('comment')
                    ->label('Комментарий к сделке')
                    ->limit(30)
                    ->toggleable(),
                TextColumn::make('source')
                    ->label('Источник')
                    ->toggleable(),
                TextColumn::make('responsible')
                    ->label('Ответственный')
                    ->toggleable(),
                TextColumn::make('paid_total')
                    ->label('Оплачено')
                    ->money('RUB', locale: 'ru')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->striped()
            ->filters([
                SelectFilter::make('status')
                    ->label('Статус')
                    ->options(Deal::STATUS_LABELS)
                    ->multiple(),
                SelectFilter::make('storage')
                    ->label('Склад выдачи')
                    ->options(fn (): array => Deal::query()
                        ->distinct()
                        ->orderBy('storage')
                        ->pluck('storage', 'storage')
                        ->all()),
                SelectFilter::make('source')
                    ->label('Источник')
                    ->options(fn (): array => Deal::query()
                        ->whereNotNull('source')
                        ->where('source', '!=', '')
                        ->distinct()
                        ->orderBy('source')
                        ->pluck('source', 'source')
                        ->all()),
                SelectFilter::make('responsible')
                    ->label('Ответственный')
                    ->options(fn (): array => Deal::query()
                        ->whereNotNull('responsible')
                        ->where('responsible', '!=', '')
                        ->distinct()
                        ->orderBy('responsible')
                        ->pluck('responsible', 'responsible')
                        ->all()),
                Filter::make('payment_state')
                    ->label('Оплата')
                    ->schema([
                        Select::make('state')
                            ->label('Состояние оплаты')
                            ->options(Deal::PAYMENT_LABELS)
                            ->placeholder('Любое'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['state'] ?? null) {
                            Deal::PAYMENT_UNPAID => $query->where('paid_total', '<=', 0),
                            Deal::PAYMENT_PARTIAL => $query->where('paid_total', '>', 0)
                                ->whereColumn('paid_total', '<', 'total'),
                            Deal::PAYMENT_PAID => $query->whereRaw('paid_total >= total - 0.009'),
                            Deal::PAYMENT_OVERPAID => $query->whereRaw('paid_total > total + 0.009'),
                            default => $query,
                        };
                    }),
                Filter::make('overdue')
                    ->label('Просроченный резерв')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->overdue()),
                Filter::make('created_at')
                    ->label('Дата создания')
                    ->schema([
                        DatePicker::make('from')->label('С'),
                        DatePicker::make('until')->label('По'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('created_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->emptyStateHeading('Сделок пока нет')
            ->emptyStateDescription('Создайте первую сделку — она появится в этом списке.');
    }
}
