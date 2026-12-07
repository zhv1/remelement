<?php

namespace App\Console\Commands;

use App\Models\Carsrc;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\BazonService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SyncBazonProducts extends Command
{
    protected $signature = 'bazon:sync-products';

    protected $description = 'Синхронизация товаров из Bazon';

    public function handle(BazonService $bazon)
    {
        $this->info('Синхронизация автомобилей-доноров...');
        $carsrcIds = $this->syncCarsrcs($bazon);
        $productIds = Product::query()->pluck('id', 'bazon_id');
        $localReservations = OrderItem::query()
            ->whereHas('order', fn ($query) => $query->whereIn('status', Order::ACTIVE_STATUSES))
            ->selectRaw('product_id, SUM(quantity) as quantity')
            ->groupBy('product_id')
            ->pluck('quantity', 'product_id');

        $this->info('Синхронизация товаров...');
        $offset = 0;
        $limit = 500;
        $total = 0;

        do {
            $data = $bazon->getProductsWithChars($offset, $limit);
            $products = $data['products_with_chars'] ?? [];
            $found = $data['found'] ?? 0;

            foreach ($products as $productData) {
                $productId = $productIds[$productData['id']] ?? null;
                if (! $productId && ! array_key_exists('pictures_urls', $productData)) {
                    $productData = $bazon->getProduct((int) $productData['id']);
                }

                $localReserved = $productId ? (float) ($localReservations[$productId] ?? 0) : 0;
                $this->saveProduct($productData, $carsrcIds, $localReserved);
                $total++;
            }

            $offset += $limit;
            $this->info("Обработано: {$offset} из {$found}");
        } while ($offset < $found);

        // Сбрасываем кеши, которые зависят от состава товаров
        Cache::forget('catalog_categories');
        Cache::forget('catalog_partnames_v3');
        Cache::forget('home_stats');
        Cache::forget('sitemap_xml');

        $this->info("Готово. Всего товаров: {$total}");
    }

    protected function syncCarsrcs(BazonService $bazon): array
    {
        $ids = [];
        $offset = 0;
        $limit = 500;

        do {
            $data = $bazon->getCarsrcs($offset, $limit);
            $carsrcs = $data['carsrcs'] ?? [];
            $found = $data['found'] ?? 0;

            foreach ($carsrcs as $carData) {
                $carsrc = Carsrc::updateOrCreate(
                    ['bazon_id' => $carData['id']],
                    [
                        'number' => $carData['number'] ?? null,
                        'mark' => $carData['mark'] ?? null,
                        'model' => $carData['model'] ?? null,
                        'body' => $carData['body'] ?? null,
                        'motor' => $carData['motor'] ?? null,
                        'year' => $carData['year'] ?? null,
                        'vin' => $carData['vin'] ?? null,
                        'color' => $carData['color'] ?? null,
                    ]
                );
                $ids[(int) $carData['id']] = $carsrc->id;
            }

            $offset += $limit;
        } while ($offset < $found);

        return $ids;
    }

    protected function saveProduct(array $data, array $carsrcIds = [], float $localReserved = 0): void
    {
        // Определяем категорию по типу товара
        $categorySlug = match ($data['type']) {
            'part' => 'zapchasti',
            'tire' => 'shiny',
            'disk' => 'diski',
            'wheel' => 'kolesa',
            'service' => 'uslugi',
            default => 'prochee',
        };

        $productData = [
            'bazon_id' => $data['id'],
            'name' => $data['name'],
            'type' => $data['type'],
            'price' => $data['price'] ?? 0,
            'amount' => $data['amount'] ?? 0,
            'reserved' => (float) ($data['reserved'] ?? 0) + $localReserved,
            'carsrc_id' => isset($data['carsrc_id']) ? ($carsrcIds[(int) $data['carsrc_id']] ?? null) : null,
            'category_slug' => $categorySlug,
            // Денормализованные колонки для быстрой фильтрации и поиска
            'partname_name' => $data['partname_name'] ?? null,
            'mfrnumber' => $data['mfrnumber'] ?? null,
            'manufacturer' => $data['manufacturer'] ?? null,
            'left_right_rus' => $data['left_right_rus'] ?? null,
            'front_back_rus' => $data['front_back_rus'] ?? null,
        ];

        if (array_key_exists('pictures_urls', $data)) {
            $productData['pictures_urls'] = $data['pictures_urls'];
        }

        $characteristics = [];

        if ($data['type'] === 'part') {
            $characteristics = [
                'manufacturer' => $data['manufacturer'] ?? null,
                'mfrnumber' => $data['mfrnumber'] ?? null,
                'crossnumbers' => $data['crossnumbers'] ?? [],
                'partname_name' => $data['partname_name'] ?? null,
                'comment' => $data['comment'] ?? null,
                'color' => $data['color'] ?? null,
                'marking' => $data['marking'] ?? null,
                'left_right_rus' => $data['left_right_rus'] ?? null,
                'front_back_rus' => $data['front_back_rus'] ?? null,
            ];
        } elseif ($data['type'] === 'tire') {
            $characteristics = [
                'tire_model' => $data['tire_model'] ?? null,
                'tire_producer' => $data['tire_producer'] ?? null,
                'tire_season_rus' => $data['tire_season_rus'] ?? null,
                'tire_width' => $data['tire_width'] ?? null,
                'tire_height' => $data['tire_height'] ?? null,
                'tire_load_coef' => $data['tire_load_coef'] ?? null,
                'tire_speed_index' => $data['tire_speed_index'] ?? null,
                'comment' => $data['comment'] ?? null,
            ];
        } elseif ($data['type'] === 'disk') {
            $characteristics = [
                'disk_model' => $data['disk_model'] ?? null,
                'disk_dia' => $data['disk_dia'] ?? null,
                'disk_et' => $data['disk_et'] ?? null,
                'disk_pcd' => $data['disk_pcd'] ?? null,
                'disk_width' => $data['disk_width'] ?? null,
                'disk_producer' => $data['disk_producer'] ?? null,
                'comment' => $data['comment'] ?? null,
            ];
        } elseif ($data['type'] === 'wheel') {
            $characteristics = [
                'disk_model' => $data['disk_model'] ?? null,
                'disk_dia' => $data['disk_dia'] ?? null,
                'disk_et' => $data['disk_et'] ?? null,
                'disk_pcd' => $data['disk_pcd'] ?? null,
                'tire_model' => $data['tire_model'] ?? null,
                'tire_producer' => $data['tire_producer'] ?? null,
                'tire_season_rus' => $data['tire_season_rus'] ?? null,
                'comment' => $data['comment'] ?? null,
            ];
        } elseif ($data['type'] === 'service') {
            $characteristics = [
                'comment' => $data['comment'] ?? null,
            ];
        }

        $productData['characteristics'] = $characteristics;

        Product::updateOrCreate(
            ['bazon_id' => $productData['bazon_id']],
            $productData
        );
    }
}
