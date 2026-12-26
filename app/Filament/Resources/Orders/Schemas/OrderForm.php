<?php

namespace App\Filament\Resources\Orders\Schemas;

use App\Models\Order;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Статус')
                ->schema([
                    Select::make('status')
                        ->label('Статус заказа')
                        ->options([
                            'new' => 'Новый',
                            'processing' => 'В обработке',
                            'ready' => 'Готов к выдаче',
                            'completed' => 'Выполнен',
                            'cancelled' => 'Отменён',
                        ])
                        ->disabled(fn (?Order $record): bool => $record && in_array($record->status, Order::TERMINAL_STATUSES, true))
                        ->dehydrated()
                        ->required(),
                ]),

            Section::make('Bazon')
                ->visible(fn (?Order $record): bool => $record?->status === Order::STATUS_COMPLETED)
                ->columns(2)
                ->schema([
                    TextInput::make('bazon_export_status')
                        ->label('Статус передачи')
                        ->formatStateUsing(fn (?string $state): string => Order::BAZON_EXPORT_STATUS_LABELS[$state] ?? $state ?? '')
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('bazon_sale_id')
                        ->label('ID сделки')
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('bazon_exported_at')
                        ->label('Передан')
                        ->disabled()
                        ->dehydrated(false),
                    TextInput::make('bazon_export_attempts')
                        ->label('Попыток')
                        ->disabled()
                        ->dehydrated(false),
                    Textarea::make('bazon_export_error')
                        ->label('Последняя ошибка')
                        ->disabled()
                        ->dehydrated(false)
                        ->columnSpanFull(),
                ]),

            Section::make('Клиент')
                ->columns(2)
                ->schema([
                    TextInput::make('customer_name')->label('Имя')->required(),
                    TextInput::make('customer_phone')->label('Телефон')->required(),
                    TextInput::make('customer_email')->label('Email')->email(),
                    Textarea::make('customer_comment')->label('Комментарий')->columnSpanFull(),
                ]),

            Section::make('Доставка')
                ->columns(2)
                ->schema([
                    Select::make('delivery_type')
                        ->label('Способ получения')
                        ->options([
                            'pickup' => 'Самовывоз',
                            'delivery' => 'Доставка ТК',
                        ])
                        ->required(),
                    Select::make('delivery_company')
                        ->label('Транспортная компания')
                        ->options([
                            'cdek' => 'СДЭК',
                            'energia' => 'Энергия',
                        ]),
                    TextInput::make('delivery_city')->label('Город'),
                    TextInput::make('delivery_point')->label('Пункт выдачи СДЭК'),
                    TextInput::make('delivery_cost')->label('Доставка до ТК, ₽')->numeric(),
                    TextInput::make('customer_lastname')->label('Фамилия'),
                    TextInput::make('customer_middlename')->label('Отчество'),
                ]),
        ]);
    }
}
