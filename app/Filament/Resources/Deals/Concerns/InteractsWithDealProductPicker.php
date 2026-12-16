<?php

namespace App\Filament\Resources\Deals\Concerns;

use App\Models\Deal;
use App\Models\Product;
use App\Services\DealService;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Подбор товаров в сделку через модальное окно с поиском.
 *
 * Используется страницами создания и редактирования сделки.
 */
trait InteractsWithDealProductPicker
{
    public string $productPickerSearch = '';

    /** @var array<int, int> ID товара => количество */
    public array $productPickerPicked = [];

    /**
     * Найденные товары для таблицы в модальном окне.
     *
     * @return Collection<int, Product>
     */
    public function productPickerResults(): Collection
    {
        $search = trim($this->productPickerSearch);

        return Product::query()
            ->select(['id', 'name', 'mfrnumber', 'manufacturer', 'price', 'amount', 'reserved'])
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';

                $query->where(function ($query) use ($search, $like) {
                    $query->where('name', 'like', $like)
                        ->orWhere('mfrnumber', 'like', $like)
                        ->orWhere('manufacturer', 'like', $like)
                        ->orWhere('search_index', 'like', '%'.Product::buildSearchIndex($search).'%');
                });
            })
            ->orderByRaw('case when (amount - reserved) > 0 then 0 else 1 end')
            ->orderBy('name')
            ->limit(30)
            ->get();
    }

    public function getProductPickerCountProperty(): int
    {
        return (int) array_sum($this->productPickerPicked);
    }

    public function pickProduct(int $productId): void
    {
        $this->productPickerPicked[$productId] = min(999, ($this->productPickerPicked[$productId] ?? 0) + 1);
    }

    public function unpickProduct(int $productId): void
    {
        $quantity = ($this->productPickerPicked[$productId] ?? 0) - 1;

        if ($quantity <= 0) {
            unset($this->productPickerPicked[$productId]);

            return;
        }

        $this->productPickerPicked[$productId] = $quantity;
    }

    public function resetProductPicker(): void
    {
        $this->productPickerPicked = [];
        $this->productPickerSearch = '';
    }

    public function applyPickedProducts(): void
    {
        if ($this->productPickerPicked === []) {
            return;
        }

        /** @var Collection<int, Product> $products */
        $products = Product::query()
            ->select(['id', 'name', 'price', 'amount', 'reserved'])
            ->whereIn('id', array_keys($this->productPickerPicked))
            ->get()
            ->keyBy('id');

        try {
            $record = $this->getRecord();

            if ($record instanceof Deal) {
                $this->addPickedProductsToDeal($record, $products);
            } else {
                $this->appendPickedProductsToForm($products);
            }
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Не удалось добавить позиции')
                ->body(collect($exception->errors())->flatten()->first())
                ->send();

            return;
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->danger()
                ->title('Ошибка')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        $this->dispatch('close-modal', id: 'deal-product-picker');

        Notification::make()
            ->success()
            ->title('Позиции добавлены')
            ->send();

        $this->resetProductPicker();
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    protected function addPickedProductsToDeal(Deal $deal, Collection $products): void
    {
        // В сделке с активным резервом проверяем остаток заранее,
        // чтобы не добавлять позиции частично.
        if ($deal->hasStockReserved()) {
            foreach ($this->productPickerPicked as $productId => $quantity) {
                $product = $products->get($productId);

                if (! $product) {
                    continue;
                }

                if ((float) $product->available + 0.0001 < $quantity) {
                    throw ValidationException::withMessages([
                        'quantity' => sprintf(
                            'Недостаточно товара «%s»: доступно %d шт.',
                            $product->name,
                            (int) $product->available
                        ),
                    ]);
                }
            }
        }

        $service = app(DealService::class);

        foreach ($this->productPickerPicked as $productId => $quantity) {
            $product = $products->get($productId);

            if (! $product) {
                continue;
            }

            $service->addItem($deal, [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'price' => (float) $product->price,
            ]);
        }

        $this->record->refresh();
        $this->dispatch('deal-items-updated');
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    protected function appendPickedProductsToForm(Collection $products): void
    {
        $items = is_array($this->data['items'] ?? null) ? $this->data['items'] : [];

        foreach ($this->productPickerPicked as $productId => $quantity) {
            $product = $products->get($productId);

            if (! $product) {
                continue;
            }

            $items[(string) Str::uuid()] = [
                'product_id' => $product->id,
                'quantity' => $quantity,
                'price' => (float) $product->price,
            ];
        }

        $this->data['items'] = $items;
    }
}
