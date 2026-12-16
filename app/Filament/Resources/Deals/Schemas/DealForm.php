<?php

namespace App\Filament\Resources\Deals\Schemas;

use App\Models\Deal;
use App\Models\Product;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class DealForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Клиент')
                ->columns(3)
                ->schema([
                    TextInput::make('client_name')
                        ->label('Клиент')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('client_phone')
                        ->label('Телефон')
                        ->tel()
                        ->maxLength(25),
                    TextInput::make('client_email')
                        ->label('Email')
                        ->email()
                        ->maxLength(255),
                    Select::make('user_id')
                        ->label('Пользователь портала')
                        ->relationship('user', 'name')
                        ->searchable()
                        ->preload()
                        ->placeholder('Не привязан'),
                    Select::make('order_id')
                        ->label('Заказ сайта')
                        ->relationship('order', 'number')
                        ->searchable()
                        ->preload()
                        ->placeholder('Без заказа'),
                ]),

            Section::make('Сделка')
                ->columns(2)
                ->schema([
                    TextInput::make('storage')
                        ->label('Склад выдачи')
                        ->required()
                        ->default('Софийская'),
                    TextInput::make('responsible')
                        ->label('Ответственный'),
                    TextInput::make('source')
                        ->label('Источник сделки')
                        ->placeholder('Сайт, звонок, Дром…'),
                    Textarea::make('comment')
                        ->label('Комментарий к сделке')
                        ->rows(3),
                    Textarea::make('delivery_comment')
                        ->label('Комментарий к доставке')
                        ->rows(3),
                ]),

            Section::make('Позиции')
                ->schema([
                    View::make('filament.deals.product-picker')
                        ->visible(fn (?Deal $record): bool => ! $record?->isTerminal()),
                    Repeater::make('items')
                        ->hiddenLabel()
                        ->hiddenOn('edit')
                        ->addable(false)
                        ->reorderable(false)
                        ->defaultItems(0)
                        ->itemLabel(fn (array $state): ?string => filled($state['product_id'] ?? null)
                            ? Product::find($state['product_id'])?->name
                            : null)
                        ->schema([
                            Select::make('product_id')
                                ->label('Товар')
                                ->searchable()
                                ->required()
                                ->getSearchResultsUsing(fn (string $search): array => Product::query()
                                    ->where(function ($query) use ($search) {
                                        $query->where('name', 'like', "%{$search}%")
                                            ->orWhere('mfrnumber', 'like', "%{$search}%")
                                            ->orWhere('manufacturer', 'like', "%{$search}%");
                                    })
                                    ->orderBy('name')
                                    ->limit(50)
                                    ->get()
                                    ->mapWithKeys(fn (Product $product) => [
                                        $product->id => $product->name.' — '.number_format((float) $product->price, 0, ',', ' ').' ₽',
                                    ])
                                    ->all())
                                ->getOptionLabelUsing(fn ($value): ?string => Product::find($value)?->name)
                                ->live()
                                ->afterStateUpdated(function (Set $set, $state) {
                                    if ($product = Product::find($state)) {
                                        $set('price', (float) $product->price);
                                    }
                                }),
                            TextInput::make('quantity')
                                ->label('Кол-во')
                                ->numeric()
                                ->default(1)
                                ->minValue(1)
                                ->required(),
                            TextInput::make('price')
                                ->label('Цена, ₽')
                                ->numeric()
                                ->required(),
                        ])
                        ->columns(3),
                ]),

            Section::make('Резерв')
                ->hiddenOn('edit')
                ->columns(2)
                ->schema([
                    Checkbox::make('reserve_now')
                        ->label('Зарезервировать сразу')
                        ->default(true)
                        ->helperText('Товары будут удержаны на складе до указанной даты.'),
                    DatePicker::make('reserve_until')
                        ->label('Резерв до')
                        ->default(fn () => now()->addDays(Deal::DEFAULT_RESERVE_DAYS))
                        ->minDate(today()),
                ]),

            Section::make('Суммы')
                ->hiddenOn('create')
                ->columns(3)
                ->schema([
                    Placeholder::make('total_view')
                        ->label('Сумма сделки')
                        ->content(fn (?Deal $record): string => $record
                            ? number_format((float) $record->total, 2, ',', ' ').' ₽'
                            : '—'),
                    Placeholder::make('paid_view')
                        ->label('Оплачено')
                        ->content(fn (?Deal $record): string => $record
                            ? number_format((float) $record->paid_total, 2, ',', ' ').' ₽'
                            : '—'),
                    Placeholder::make('balance_view')
                        ->label('Осталось оплатить')
                        ->content(fn (?Deal $record): string => $record
                            ? number_format((float) $record->balance, 2, ',', ' ').' ₽'
                            : '—'),
                ]),
        ]);
    }
}
