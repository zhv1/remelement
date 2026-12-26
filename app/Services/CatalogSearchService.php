<?php

namespace App\Services;

use App\Support\RuStemmer;
use Illuminate\Database\Eloquent\Builder;

class CatalogSearchService
{
    /**
     * Слова от четырёх символов ищет FULLTEXT-индекс MySQL. Короткие токены
     * и артикулы со спецсимволами используют LIKE, поэтому «АКБ» не зависит
     * от настройки innodb_ft_min_token_size. Условия токенов соединяются через AND,
     * варианты словоформ и синонимов внутри токена — через OR.
     */
    public function apply(Builder $query, string $search): void
    {
        $tokens = preg_split('/\s+/u', RuStemmer::normalize(trim($search))) ?: [];

        foreach ($tokens as $token) {
            $fullTextVariants = [];
            $likeVariants = [];

            foreach (RuStemmer::expand($token) as $variant) {
                if (mb_strlen($variant) >= 4 && preg_match('/^[\p{L}\p{N}]+$/u', $variant)) {
                    $fullTextVariants[] = $variant.'*';
                } else {
                    $likeVariants[] = $variant;
                }
            }

            $query->where(function ($q) use ($fullTextVariants, $likeVariants) {
                if ($fullTextVariants !== []) {
                    $q->orWhereRaw('MATCH (search_index) AGAINST (? IN BOOLEAN MODE)', [
                        implode(' ', array_unique($fullTextVariants)),
                    ]);
                }

                foreach (array_unique($likeVariants) as $variant) {
                    $escaped = addcslashes($variant, '%_!');
                    $q->orWhereRaw("search_index LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
                }
            });
        }
    }
}
