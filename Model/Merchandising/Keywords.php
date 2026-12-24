<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Merchandising;

final class Keywords
{
    private const QUERY_TERMS = 8;
    private const SKU_TERMS = 4;
    private const WORDS = 40;
    private const STOP = 'about after all also always and another any are article because been before being best both buying can could did does each first for from get guide had has have help here how into just latest learn made make many may more most much must need never new news next now off only other our out over part people product products read really right same see should some such than that the their them then there these they thing things this those through time today too under use used using very want was ways well were what when where which while who why will with would you your';

    /** @return array{weights: array<string, int>, sku_terms: array<string, int>, text: string} */
    public function article(string $title, string $excerpt, string $body): array
    {
        $body = mb_strcut($body, 0, 65536, 'UTF-8');
        $body = (string)preg_replace('~<(script|style|template|noscript)\b[^>]*>.*?(?:</\1\s*>|$)~is', ' ', $body);
        $body = html_entity_decode(strip_tags(str_replace('<', ' <', $body)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $weights = [];
        $skuTerms = [];
        $text = [];
        foreach ([[$title, 8], [$excerpt, 5], [$body, 2]] as [$field, $weight]) {
            preg_match_all('/[\p{L}\p{N}]+(?:[-_.][\p{L}\p{N}]+)*/u', $field, $parts);
            foreach ($parts[0] as $part) {
                if (count($skuTerms) >= self::SKU_TERMS) {
                    break;
                }
                if (strlen($part) <= 64 && $this->looksLikeSku($part)) {
                    $skuTerms[mb_strtolower($part)] = 16;
                }
            }
            $words = $this->words($field);
            $text[] = implode(' ', $words);
            foreach (array_count_values($words) as $word => $count) {
                if ($this->meaningful((string)$word)) {
                    $weights[$word] = min(14, ($weights[$word] ?? 0) + $weight + min($count - 1, 2));
                }
            }
        }
        arsort($weights, SORT_NUMERIC);
        return ['weights' => array_slice($weights, 0, self::WORDS, true), 'sku_terms' => $skuTerms, 'text' => implode(' | ', $text)];
    }

    public function queryTerms(array $article): array
    {
        return array_slice($article['sku_terms'] + $article['weights'], 0, self::QUERY_TERMS, true);
    }

    /** @return list<array{value: string, label: string, terms: list<string>}> */
    public function rank(array $article, array $candidates, int $limit): array
    {
        $matches = [];
        $text = ' ' . $article['text'] . ' ';
        foreach ($candidates as $candidate) {
            $value = $candidate['value'];
            $name = $this->words($candidate['label']);
            $nameWords = array_unique(array_filter($name, $this->meaningful(...)));
            $terms = array_values(array_intersect($nameWords, array_keys($article['weights'])));
            $score = 0;
            foreach ($terms as $term) {
                $score += $article['weights'][$term];
            }
            $sku = implode(' ', $this->words($value));
            $skuMatch = $sku !== '' && $this->looksLikeSku($value)
                && str_contains($text, ' ' . $sku . ' ');
            $phraseMatch = count($nameWords) > 1 && str_contains($text, ' ' . implode(' ', $name) . ' ');
            if (!$skuMatch && !$phraseMatch && ($score < 5 || (count($terms) === 1 && count($nameWords) > 1
                && ($score < 8 || mb_strlen($terms[0]) < 6)))) {
                continue;
            }
            $matches[] = [
                'value' => $value,
                'label' => $candidate['label'],
                'terms' => $terms ?: [$value],
                'score' => $score + ($skuMatch ? 30 : 0) + ($phraseMatch ? 12 : 0) + count($terms),
            ];
        }
        usort($matches, static fn (array $a, array $b): int => ($b['score'] <=> $a['score'])
            ?: strcmp($a['value'], $b['value']));
        return array_map(static function (array $match): array {
            unset($match['score']);
            return $match;
        }, array_slice($matches, 0, $limit));
    }

    private function looksLikeSku(string $value): bool
    {
        return (bool)preg_match('/\p{L}.*\p{N}|\p{N}.*\p{L}|\p{L}{2,}[-_.]\p{L}{2,}/u', $value);
    }

    private function words(string $value): array
    {
        $value = mb_strtolower(\Normalizer::normalize($value) ?: $value, 'UTF-8');
        $iterator = \IntlBreakIterator::createWordInstance('und');
        $iterator->setText($value);
        $words = [];
        foreach ($iterator->getPartsIterator() as $part) {
            preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}]*/u', $part, $matches);
            array_push($words, ...$matches[0]);
        }
        return $words;
    }

    private function meaningful(string $word): bool
    {
        $length = mb_strlen($word);
        return $length <= 48 && ($length >= 3 || ($length === 2 && preg_match('/[^\x00-\x7F]/', $word)))
            && preg_match('/\p{L}/u', $word) && !str_contains(' ' . self::STOP . ' ', ' ' . $word . ' ');
    }
}
