<?php

namespace App\Console\Commands;

use App\Models\Carsrc;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\BazonService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SyncBazonProducts extends Command
{
    protected const CURSOR_KEY = 'bazon_products_synced_until';

    protected const OVERLAP_SECONDS = 300;

    protected $signature = 'bazon:sync-products
                            {--incremental : Загрузить только изменения после последнего успешного запуска}
                            {--since= : Начало окна изменений в формате YYYY-MM-DDTHH:MM:SS (UTC)}';

    protected $description = 'Синхронизация товаров из Bazon API v2';

    public function handle(BazonService $bazon): int
    {
        $syncedUntil = CarbonImmutable::now('UTC');
        $cursor = $this->option('since') ?: Cache::get(self::CURSOR_KEY);
        $incremental = $this->option('incremental') || $this->option('since');

        if ($incremental && ! $cursor) {
            $this->info('Курсор отсутствует. Выполняется первоначальная полная синхронизация.');
            $incremental = false;
        }

        $productFilters = [];
        $carsrcFilters = [];

        if ($incremental) {
            $since = CarbonImmutable::parse($cursor, 'UTC')->subSeconds(self::OVERLAP_SECONDS);
            $max = $syncedUntil->format('Y-m-d\TH:i:s');
            $productFilters = [
                'min_updated_at' => $since->format('Y-m-d\TH:i:s'),
                'max_updated_at' => $max,
                'order_by' => 'updated_at',
                'order' => 'asc',
            ];
            $carsrcFilters = [
                'min_created_at' => $since->format('Y-m-d\TH:i:s'),
                'max_created_at' => $max,
            ];
            $this->info("Инкрементальная синхронизация: {$productFilters['min_updated_at']} — {$max} UTC");
        } else {
            $this->info('Полная синхронизация.');
        }

        $carsrcIds = Carsrc::query()->pluck('id', 'bazon_id')->all();
        $this->info('Синхронизация автомобилей-доноров...');
        $carsrcIds = $this->syncCarsrcs($bazon, $carsrcFilters, $carsrcIds);
        $productIds = Product::query()->pluck('id', 'bazon_id');
        $localReservations = OrderItem::query()
            ->whereHas('order', fn ($query) => $query
                ->whereIn('status', Order::ACTIVE_STATUSES)
                ->orWhere(fn ($query) => $query
                    ->where('status', Order::STATUS_COMPLETED)
                    ->whereIn('bazon_export_status', Order::BAZON_EXPORT_UNFINISHED_STATUSES)))
            ->selectRaw('product_id, SUM(quantity) as quantity')
            ->groupBy('product_id')
            ->pluck('quantity', 'product_id');

        $this->info('Синхронизация товаров...');
        $total = $this->syncProducts($bazon, $productFilters, $carsrcIds, $productIds, $localReservations);

        if ($incremental) {
            $archived = $this->syncProducts(
                $bazon,
                [...$productFilters, 'only_archived' => true],
                $carsrcIds,
                $productIds,
                $localReservations,
                true
            );
            $this->info("Архивных изменений: {$archived}");
        }

        Cache::forget('catalog_categories');
        Cache::forget('catalog_partnames_v3');
        Cache::forget('home_stats');
        Cache::forget('sitemap_xml');
        Cache::forever(self::CURSOR_KEY, $syncedUntil->format('Y-m-d\TH:i:s'));

        $this->info("Готово. Обработано товаров: {$total}");

        return self::SUCCESS;
    }

    protected function syncCarsrcs(BazonService $bazon, array $filters, array $ids): array
    {
        $offset = 0;
        $limit = 500;

        do {
            $data = $filters
                ? $bazon->getCarsrcs($offset, $limit, $filters)
                : $bazon->getCarsrcs($offset, $limit);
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

    protected function syncProducts(
        BazonService $bazon,
        array $filters,
        array $carsrcIds,
        Collection $productIds,
        Collection $localReservations,
        bool $archived = false
    ): int {
        $offset = 0;
        $limit = 500;
        $total = 0;

        do {
            $data = $filters
                ? $bazon->getProductsWithChars($offset, $limit, $filters)
                : $bazon->getProductsWithChars($offset, $limit);
            $products = $data['products_with_chars'] ?? [];
            $found = $data['found'] ?? 0;

            foreach ($products as $productData) {
                $productId = $productIds[$productData['id']] ?? null;
                if (! $productId && ! array_key_exists('pictures_urls', $productData)) {
                    $productData = $bazon->getProduct((int) $productData['id']);
                }

                $localReserved = $productId ? (float) ($localReservations[$productId] ?? 0) : 0;
                $this->saveProduct($productData, $carsrcIds, $localReserved, $archived);
                $total++;
            }

            $offset += $limit;
            $this->info('Обработано: '.min($offset, $found)." из {$found}");
        } while ($offset < $found);

        return $total;
    }

    protected function saveProduct(array $data, array $carsrcIds = [], float $localReserved = 0, bool $archived = false): void
    {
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
            'amount' => $archived ? 0 : ($data['amount'] ?? 0),
            'reserved' => (float) ($data['reserved'] ?? 0) + $localReserved,
            'carsrc_id' => isset($data['carsrc_id']) ? ($carsrcIds[(int) $data['carsrc_id']] ?? null) : null,
            'category_slug' => $categorySlug,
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
