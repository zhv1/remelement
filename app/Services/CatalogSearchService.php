<?php

namespace App\Services;

use App\Support\RuStemmer;
use Illuminate\Database\Eloquent\Builder;

class CatalogSearchService
{
    /**
     * Токенизированный case-insensitive поиск по search_index.
     * Кириллические токены дополнительно ищутся по основе слова (без окончания):
     * «свечи» → «свеч» находит и «Свеча», и «свечи». Артикулы не стеммятся.
     * Токены из групп синонимов расширяются: «дворники» находит «Щётка».
     */
    public function apply(Builder $query, string $search): void
    {
        $tokens = preg_split('/\s+/u', RuStemmer::normalize(trim($search))) ?: [];

        foreach ($tokens as $token) {
            $variants = RuStemmer::expand($token);

            $query->where(function ($q) use ($variants) {
                foreach ($variants as $variant) {
                    $escaped = addcslashes($variant, '%_!');
                    $q->orWhereRaw("search_index LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
                }
            });
        }
    }
}
