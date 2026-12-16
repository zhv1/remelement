@php
    $picked = $this->productPickerPicked;
    $results = $this->productPickerResults();
    $pickedCount = $this->productPickerCount;

    $countWord = match (true) {
        $pickedCount % 10 === 1 && $pickedCount % 100 !== 11 => 'товар',
        $pickedCount % 10 >= 2 && $pickedCount % 10 <= 4 && ($pickedCount % 100 < 10 || $pickedCount % 100 >= 20) => 'товара',
        default => 'товаров',
    };
@endphp

<div class="deal-picker">
    <x-filament::modal
        id="deal-product-picker"
        width="5xl"
        heading="Добавить товары"
        :close-by-clicking-away="false"
    >
        <x-slot name="trigger">
            <x-filament::button type="button" color="gray" icon="heroicon-o-plus">
                Добавить товар
            </x-filament::button>
        </x-slot>

        <div class="deal-picker__body">
            <div class="deal-picker__search">
                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                    <x-filament::input
                        type="search"
                        wire:model.live.debounce.300ms="productPickerSearch"
                        placeholder="Поиск по названию, номеру или производителю"
                        autocomplete="off"
                        autofocus
                    />
                </x-filament::input.wrapper>

                <span class="deal-picker__hint" wire:loading wire:target="productPickerSearch">
                    Поиск…
                </span>
            </div>

            <div class="deal-picker__table-wrap">
                <table class="deal-picker__table">
                    <thead>
                        <tr>
                            <th>Номер</th>
                            <th>Наименование</th>
                            <th class="deal-picker__num">Цена</th>
                            <th class="deal-picker__num">Наличие</th>
                            <th class="deal-picker__num">Кол-во</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($results as $product)
                            <tr @class(['deal-picker__row--picked' => isset($picked[$product->id])])>
                                <td class="deal-picker__muted">
                                    {{ $product->mfrnumber ?: '—' }}
                                </td>
                                <td>
                                    <div class="deal-picker__name">{{ $product->name }}</div>
                                    <div class="deal-picker__muted">
                                        {{ $product->manufacturer ?: 'Без производителя' }}
                                    </div>
                                </td>
                                <td class="deal-picker__num">
                                    {{ number_format((float) $product->price, 0, ',', ' ') }} ₽
                                </td>
                                <td class="deal-picker__num">
                                    @if ($product->available > 0)
                                        <span class="deal-picker__stock deal-picker__stock--ok">
                                            {{ (int) $product->available }} шт.
                                        </span>
                                    @else
                                        <span class="deal-picker__stock deal-picker__stock--none">нет</span>
                                    @endif
                                </td>
                                <td class="deal-picker__num">
                                    @if (isset($picked[$product->id]))
                                        <div class="deal-picker__stepper">
                                            <button
                                                type="button"
                                                class="deal-picker__step"
                                                wire:click="unpickProduct({{ $product->id }})"
                                                aria-label="Уменьшить количество"
                                            >−</button>
                                            <span>{{ $picked[$product->id] }}</span>
                                            <button
                                                type="button"
                                                class="deal-picker__step"
                                                wire:click="pickProduct({{ $product->id }})"
                                                aria-label="Увеличить количество"
                                            >+</button>
                                        </div>
                                    @else
                                        <button
                                            type="button"
                                            class="deal-picker__add"
                                            wire:click="pickProduct({{ $product->id }})"
                                            aria-label="Добавить товар"
                                        >+</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="deal-picker__empty">
                                    Ничего не найдено. Уточните запрос.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="deal-picker__footer">
                <div class="deal-picker__muted">
                    Найдено: {{ $results->count() }}
                </div>

                <div class="deal-picker__actions">
                    @if ($pickedCount > 0)
                        <x-filament::button
                            type="button"
                            color="gray"
                            wire:click="resetProductPicker"
                        >
                            Сбросить
                        </x-filament::button>
                    @endif

                    <x-filament::button
                        type="button"
                        icon="heroicon-m-arrow-right"
                        icon-position="after"
                        wire:click="applyPickedProducts"
                        :disabled="$pickedCount === 0"
                    >
                        {{ $pickedCount > 0 ? "Добавить {$pickedCount} {$countWord}" : 'Добавить товары' }}
                    </x-filament::button>
                </div>
            </div>
        </div>
    </x-filament::modal>
</div>

<style>
    .deal-picker__body {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .deal-picker__search {
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .deal-picker__search > :first-child {
        flex: 1 1 auto;
    }

    .deal-picker__hint {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    .deal-picker__table-wrap {
        max-height: 26rem;
        overflow: auto;
        border: 1px solid var(--gray-200);
        border-radius: 0.75rem;
    }

    .deal-picker__table {
        width: 100%;
        border-collapse: collapse;
        font-size: 0.875rem;
    }

    .deal-picker__table th {
        position: sticky;
        top: 0;
        z-index: 1;
        padding: 0.625rem 0.75rem;
        background: var(--gray-50);
        border-bottom: 1px solid var(--gray-200);
        color: var(--gray-500);
        font-size: 0.6875rem;
        font-weight: 600;
        letter-spacing: 0.04em;
        text-align: left;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .deal-picker__table td {
        padding: 0.5rem 0.75rem;
        border-bottom: 1px solid var(--gray-100);
        color: var(--gray-950);
        vertical-align: middle;
    }

    .deal-picker__table tbody tr:last-child td {
        border-bottom: 0;
    }

    .deal-picker__table tbody tr:hover td {
        background: color-mix(in oklab, var(--primary-500) 5%, transparent);
    }

    .deal-picker__table tbody tr.deal-picker__row--picked td {
        background: color-mix(in oklab, var(--primary-500) 12%, transparent);
    }

    .deal-picker__name {
        font-weight: 600;
        line-height: 1.3;
    }

    .deal-picker__muted {
        color: var(--gray-500);
        font-size: 0.75rem;
    }

    .deal-picker__num {
        text-align: right;
        white-space: nowrap;
    }

    .deal-picker__stock {
        display: inline-flex;
        padding: 0.125rem 0.5rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .deal-picker__stock--ok {
        background: color-mix(in oklab, var(--success-500) 15%, transparent);
        color: var(--success-600);
    }

    .deal-picker__stock--none {
        background: var(--gray-100);
        color: var(--gray-500);
    }

    .deal-picker__stepper {
        display: inline-flex;
        align-items: center;
        gap: 0.25rem;
        padding: 0.125rem;
        border: 1px solid var(--gray-300);
        border-radius: 0.5rem;
    }

    .deal-picker__stepper span {
        min-width: 1.5rem;
        font-weight: 600;
        text-align: center;
    }

    .deal-picker__step,
    .deal-picker__add {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.75rem;
        height: 1.75rem;
        border-radius: 0.375rem;
        border: 1px solid var(--gray-300);
        background: var(--gray-50);
        color: var(--gray-700);
        font-size: 1rem;
        line-height: 1;
        cursor: pointer;
        transition: background-color 0.15s ease;
    }

    .deal-picker__step:hover,
    .deal-picker__add:hover {
        background: var(--gray-100);
    }

    .deal-picker__empty {
        padding: 2rem 0.75rem;
        color: var(--gray-500);
        font-size: 0.875rem;
        text-align: center;
    }

    .deal-picker__footer {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }

    .deal-picker__actions {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    /*
     * Filament не переключает серые переменные в тёмной теме,
     * поэтому цвета таблицы задаём отдельно для .dark.
     */
    .dark .deal-picker__table td {
        border-bottom-color: rgba(255, 255, 255, 0.08);
        color: #fff;
    }

    .dark .deal-picker__table th {
        background: rgba(255, 255, 255, 0.06);
        border-bottom-color: rgba(255, 255, 255, 0.12);
        color: var(--gray-400);
    }

    .dark .deal-picker__muted {
        color: var(--gray-400);
    }

    .dark .deal-picker__table tbody tr:hover td {
        background: rgba(255, 255, 255, 0.04);
    }

    .dark .deal-picker__table tbody tr.deal-picker__row--picked td {
        background: color-mix(in oklab, var(--primary-500) 22%, transparent);
    }

    .dark .deal-picker__step,
    .dark .deal-picker__add {
        border-color: rgba(255, 255, 255, 0.16);
        background: rgba(255, 255, 255, 0.05);
        color: #fff;
    }

    .dark .deal-picker__step:hover,
    .dark .deal-picker__add:hover {
        background: rgba(255, 255, 255, 0.12);
    }

    .dark .deal-picker__stock--none {
        background: rgba(255, 255, 255, 0.08);
        color: var(--gray-400);
    }

    .dark .deal-picker__table-wrap {
        border-color: rgba(255, 255, 255, 0.12);
    }
</style>
