<?php

namespace App\Services;

use App\Models\Product;

class SimilarProductService
{
    /**
     * Подбор похожих товаров.
     *
     * Приоритеты:
     * 1. Парная деталь — то же наименование, но зеркальная сторона
     *    (правая ↔ левая, передняя ↔ задняя): именно её чаще всего ищут.
     * 2. Тот же артикул (точно, затем по префиксу) — аналоги.
     * 3. То же наименование — применимость по типу детали.
     * 4. Категория + производитель.
     * 5. Только категория.
     *
     * Дубликаты той же стороны (та же позиция, что открыта) исключаются —
     * посетитель уже смотрит на эту деталь.
     */
    public function find(Product $product, int $limit = 8): array
    {
        $results = collect();

        $add = function ($items) use (&$results, $limit): bool {
            $results = $results->merge($items)->unique('id')->take($limit)->values();

            return $results->count() >= $limit;
        };

        $base = fn () => Product::where('id', '!=', $product->id)->whereRaw('amount - reserved > 0');
        $ownSide = $this->sidePrefix($product->left_right_rus);
        $ownFb = $this->sidePrefix($product->front_back_rus);

        $excludeSameSide = function ($query) use ($ownSide) {
            if ($ownSide) {
                $query->where(function ($q) use ($ownSide) {
                    $q->whereNull('left_right_rus')
                        ->orWhere(function ($q) use ($ownSide) {
                            foreach ($this->sidePrefixVariants($ownSide) as $prefix) {
                                $q->where('left_right_rus', 'not like', $prefix.'%');
                            }
                        });
                });
            }

            return $query;
        };

        if ($product->partname_name) {
            $ownTokens = $this->nameTokens($product->name);
            $partTokens = $this->nameTokens($product->partname_name);
            $carTokens = array_values(array_diff($ownTokens, $partTokens, $this->brandTokens()));

            $findPair = function (string $column, string $oppositePrefix, ?string $keepColumn, ?string $keepPrefix) use ($base, $product, $carTokens) {
                $query = $base()->where('partname_name', $product->partname_name);
                $this->whereSidePrefix($query, $column, $oppositePrefix);

                if ($keepColumn && $keepPrefix) {
                    $this->whereSidePrefix($query, $keepColumn, $keepPrefix);
                }

                $candidates = collect();

                if ($carTokens) {
                    $sameModel = clone $query;
                    foreach ($carTokens as $token) {
                        $sameModel->where('name', 'like', "%{$token}%");
                    }
                    $candidates = $sameModel->limit(50)->get();

                    if ($candidates->isEmpty()) {
                        $candidates = (clone $query)->where(function ($q) use ($carTokens) {
                            foreach ($carTokens as $token) {
                                $q->orWhere('name', 'like', "%{$token}%");
                            }
                        })->limit(200)->get();
                    }
                }

                if ($candidates->isEmpty()) {
                    $candidates = $query->limit(200)->get();
                }

                return $this->rankPairCandidates($product, $candidates);
            };

            if ($ownSide && ($opposite = $this->oppositeSidePrefix($ownSide))) {
                $ranked = $findPair('left_right_rus', $opposite, 'front_back_rus', $ownFb);

                if ($add($ranked->take($limit))) {
                    return $results->all();
                }
            } elseif (! $ownSide && $ownFb && ($oppositeFb = $this->oppositeSidePrefix($ownFb))) {
                $ranked = $findPair('front_back_rus', $oppositeFb, null, null);

                if ($add($ranked->take($limit))) {
                    return $results->all();
                }
            }
        }

        if ($product->mfrnumber) {
            $add($excludeSameSide($base())->where('mfrnumber', $product->mfrnumber)->limit($limit)->get());

            if ($results->count() < $limit) {
                $normalized = preg_replace('/[^A-Za-z0-9]/', '', $product->mfrnumber);
                $prefix = substr($normalized, 0, max(4, (int) (strlen($normalized) * 0.7)));

                if ($prefix !== '') {
                    $add($excludeSameSide($base())->where('mfrnumber', 'like', "{$prefix}%")->limit($limit)->get());
                }
            }

            if ($results->count() >= min(4, $limit)) {
                return $results->all();
            }
        }

        if ($product->partname_name) {
            $add($excludeSameSide($base())->where('partname_name', $product->partname_name)->limit($limit)->get());

            if ($results->count() >= min(4, $limit)) {
                return $results->all();
            }
        }

        $query = $excludeSameSide($base());

        if ($product->category_slug) {
            $query->where('category_slug', $product->category_slug);
        }

        if ($product->manufacturer) {
            $query->where('manufacturer', $product->manufacturer);
        }

        $add($query->limit($limit)->get());
        if ($results->count() >= min(4, $limit)) {
            return $results->all();
        }

        if ($product->category_slug) {
            $add($excludeSameSide($base())->where('category_slug', $product->category_slug)->limit($limit)->get());
        }

        return $results->all();
    }

    protected function sidePrefix(?string $side): ?string
    {
        if (! $side) {
            return null;
        }

        $normalized = mb_strtolower(trim($side));

        return match (true) {
            str_starts_with($normalized, 'лев') => 'лев',
            str_starts_with($normalized, 'прав') => 'прав',
            str_starts_with($normalized, 'перед') => 'перед',
            str_starts_with($normalized, 'зад') => 'зад',
            default => null,
        };
    }

    protected function brandTokens(): array
    {
        return [
            'TOYOTA', 'NISSAN', 'HONDA', 'MITSUBISHI', 'MAZDA', 'SUBARU',
            'SUZUKI', 'DAIHATSU', 'LEXUS', 'ISUZU', 'HYUNDAI', 'KIA',
            'FORD', 'BMW', 'AUDI', 'VOLKSWAGEN', 'MERCEDES', 'RENAULT',
            'PEUGEOT', 'CITROEN', 'OPEL', 'VOLVO', 'SKODA', 'CHEVROLET',
            'LADA', 'ВАЗ', 'ГАЗ', 'УАЗ',
        ];
    }

    protected function whereSidePrefix($query, string $column, string $prefix): void
    {
        $query->where(function ($q) use ($column, $prefix) {
            foreach ($this->sidePrefixVariants($prefix) as $variant) {
                $q->orWhere($column, 'like', $variant.'%');
            }
        });
    }

    protected function sidePrefixVariants(string $prefix): array
    {
        return array_unique([
            $prefix,
            mb_strtoupper(mb_substr($prefix, 0, 1)).mb_substr($prefix, 1),
            mb_strtoupper($prefix),
        ]);
    }

    protected function oppositeSidePrefix(string $prefix): ?string
    {
        return match ($prefix) {
            'лев' => 'прав',
            'прав' => 'лев',
            'перед' => 'зад',
            'зад' => 'перед',
            default => null,
        };
    }

    protected function rankPairCandidates(Product $product, $candidates)
    {
        $ownTokens = $this->nameTokens($product->name);
        $ownMfr = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $product->mfrnumber));

        return $candidates->sortByDesc(function ($candidate) use ($ownTokens, $ownMfr) {
            $sharedTokens = count(array_intersect($ownTokens, $this->nameTokens($candidate->name)));
            $candidateMfr = strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $candidate->mfrnumber));
            $commonPrefix = 0;
            $maxLen = min(strlen($ownMfr), strlen($candidateMfr));

            while ($commonPrefix < $maxLen && $ownMfr[$commonPrefix] === $candidateMfr[$commonPrefix]) {
                $commonPrefix++;
            }

            return $sharedTokens * 10 + $commonPrefix;
        })->values();
    }

    protected function nameTokens(string $name): array
    {
        $tokens = preg_split('/[^A-Za-zА-Яа-яЁё0-9]+/u', mb_strtoupper($name)) ?: [];
        $stop = [
            'ЛЕВ', 'ПРАВ', 'ПЕРЕД', 'ЗАД',
            'ЛЕВАЯ', 'ПРАВАЯ', 'ПЕРЕДНЯЯ', 'ЗАДНЯЯ',
            'ЛЕВЫЙ', 'ПРАВЫЙ', 'ПЕРЕДНИЙ', 'ЗАДНИЙ',
            'ЗАДН', 'ПЕРЕДН',
        ];

        return array_values(array_filter($tokens, function ($t) use ($stop) {
            return mb_strlen($t) >= 2 && ! in_array($t, $stop, true);
        }));
    }
}
