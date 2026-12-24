<?php

namespace App\Services;

use App\Models\Product;
use App\Support\CatalogCache;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ProductSearchService
{
    /**
     * Laravel Scout (database veya Meilisearch) + Türkçe karakter/yazım hatası toleranslı arama.
     *
     * @return array{ids: list<int>, did_you_mean: ?string, used_fuzzy: bool}
     */
    public function searchProductIds(string $rawQuery): array
    {
        $query = trim($rawQuery);

        if ($query === '') {
            return [
                'ids' => [],
                'did_you_mean' => null,
                'used_fuzzy' => false,
            ];
        }

        // 1) Laravel Scout üzerinden birincil arama
        $scoutIds = [];
        try {
            $scoutIds = array_map(
                static fn (mixed $id): int => (int) $id,
                Product::search($query)->keys()->all()
            );
        } catch (Throwable) {
            $scoutIds = [];
        }

        // 2) Marka ve kategori adına göre doğrudan eşleşmeleri ekle
        $relationIds = array_map(
            static fn (mixed $id): int => (int) $id,
            Product::query()
                ->active()
                ->where(function (Builder $builder) use ($query): void {
                    $builder
                        ->whereHas('brand', fn (Builder $b) => $b->where('name', 'like', "%{$query}%"))
                        ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', "%{$query}%"));
                })
                ->pluck('id')
                ->all()
        );

        $directIds = array_values(array_unique(array_merge($scoutIds, $relationIds)));

        if ($directIds !== []) {
            return [
                'ids' => $directIds,
                'did_you_mean' => null,
                'used_fuzzy' => false,
            ];
        }

        // 3) Doğrudan sonuç yoksa: Türkçe karakter normalizasyonu + Levenshtein yazım hatası toleransı
        return $this->fuzzyMatch($query);
    }

    /**
     * @return array{ids: list<int>, did_you_mean: ?string, used_fuzzy: bool}
     */
    private function fuzzyMatch(string $query): array
    {
        $queryTokens = $this->tokenize($query);
        if ($queryTokens === []) {
            return [
                'ids' => [],
                'did_you_mean' => null,
                'used_fuzzy' => false,
            ];
        }

        $entries = CatalogCache::searchIndex();
        $scored = [];
        $bestSuggestionByQueryToken = [];

        foreach ($entries as $entry) {
            $haystackText = trim($entry['name'].' '.$entry['brand'].' '.$entry['category']);
            $rawWords = preg_split('/[^\p{L}\p{N}]+/u', $haystackText, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            $normalizedWords = [];
            foreach ($rawWords as $rawWord) {
                $norm = $this->normalize($rawWord);
                if (strlen($norm) >= 2) {
                    $normalizedWords[$norm] = $rawWord;
                }
            }

            $matchedTokenCount = 0;
            $entryScore = 0.0;

            foreach ($queryTokens as $qToken) {
                $bestTokenScore = 0.0;
                $bestRawWord = null;

                foreach ($normalizedWords as $normWord => $rawWord) {
                    if ($normWord === $qToken) {
                        $score = 1.0;
                    } elseif (str_contains($normWord, $qToken) || (strlen($normWord) >= 3 && str_contains($qToken, $normWord))) {
                        $score = 0.90;
                    } else {
                        $maxLen = max(strlen($qToken), strlen($normWord));
                        $maxDistance = $maxLen <= 5 ? 1 : 2;
                        $distance = levenshtein($qToken, $normWord);

                        if ($distance > $maxDistance) {
                            continue;
                        }

                        $score = 1.0 - ($distance / max(1, $maxLen));
                        if ($score < 0.60) {
                            continue;
                        }
                    }

                    if ($score > $bestTokenScore) {
                        $bestTokenScore = $score;
                        $bestRawWord = $rawWord;
                    }
                }

                if ($bestTokenScore > 0.0) {
                    $matchedTokenCount++;
                    $entryScore += $bestTokenScore;

                    if (
                        $bestRawWord !== null
                        && (
                            ! isset($bestSuggestionByQueryToken[$qToken])
                            || $bestTokenScore > $bestSuggestionByQueryToken[$qToken]['score']
                        )
                    ) {
                        $bestSuggestionByQueryToken[$qToken] = [
                            'word' => mb_strtolower($bestRawWord),
                            'score' => $bestTokenScore,
                        ];
                    }
                }
            }

            // Çok kelimeli sorguda tüm kelimelerin veya en az yarısının eşleşmesi gerekir
            $minRequiredMatches = count($queryTokens) === 1 ? 1 : (int) ceil(count($queryTokens) * 0.6);

            if ($matchedTokenCount >= $minRequiredMatches) {
                $scored[] = [
                    'id' => $entry['id'],
                    'score' => $entryScore + ($matchedTokenCount * 0.5),
                ];
            }
        }

        if ($scored === []) {
            return [
                'ids' => [],
                'did_you_mean' => null,
                'used_fuzzy' => false,
            ];
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $ids = array_map(static fn (array $item): int => $item['id'], $scored);

        $suggestedWords = [];
        foreach ($queryTokens as $qToken) {
            $suggestedWords[] = $bestSuggestionByQueryToken[$qToken]['word'] ?? $qToken;
        }
        $suggestion = trim(implode(' ', $suggestedWords));
        $didYouMean = $this->normalize($suggestion) !== $this->normalize($query) ? $suggestion : null;

        return [
            'ids' => $ids,
            'did_you_mean' => $didYouMean,
            'used_fuzzy' => true,
        ];
    }

    /** @return list<string> */
    private function tokenize(string $text): array
    {
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = [];

        foreach ($parts as $part) {
            $norm = $this->normalize($part);
            if (strlen($norm) >= 2) {
                $tokens[] = $norm;
            }
        }

        return array_values(array_unique($tokens));
    }

    private function normalize(string $text): string
    {
        $map = [
            'İ' => 'i', 'I' => 'i', 'ı' => 'i',
            'Ş' => 's', 'ş' => 's',
            'Ğ' => 'g', 'ğ' => 'g',
            'Ü' => 'u', 'ü' => 'u',
            'Ö' => 'o', 'ö' => 'o',
            'Ç' => 'c', 'ç' => 'c',
        ];

        $replaced = strtr($text, $map);

        return strtolower(preg_replace('/[^a-zA-Z0-9]+/', '', $replaced) ?? '');
    }
}
