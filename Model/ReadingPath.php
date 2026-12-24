<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\DB\Select;

/** Reading time and position depend only on steps visible to this reader. */
final class ReadingPath
{
    public const EMPTY_PATH = ['total_count' => 0, 'total_minutes' => 0, 'steps' => []];

    /** @return list<int> An invalid list cannot turn into a general article recommendation. */
    public static function ids(mixed $input): array
    {
        if (is_string($input) && strlen($input) <= 256) {
            $input = explode(',', $input);
        }
        if (!is_array($input) || !$input || count($input) > 12 || !array_is_list($input)) {
            return [];
        }
        $ids = [];
        foreach ($input as $part) {
            if (!(is_int($part) || is_string($part))
                || !preg_match('/^[\x09-\x0D ]*([0-9]+)[\x09-\x0D ]*$/D', (string)$part, $match)
            ) {
                return [];
            }
            $id = (int)$match[1];
            if (!$id || $id > 2147483647 || isset($ids[$id])) {
                return [];
            }
            $ids[$id] = $id;
        }
        return array_values($ids);
    }

    public static function build(Library $library, Select $visible, array $ids): array
    {
        if (!$ids) {
            return self::EMPTY_PATH;
        }
        $cards = $library->cards($visible->where('post.id IN (?)', $ids), false);
        $byId = array_column($cards, null, 'id');
        $steps = [];
        $elapsed = 0;
        foreach ($ids as $id) {
            if (!isset($byId[$id])) {
                continue;
            }
            $article = $byId[$id];
            $minutes = max(1, (int)$article['minutes']);
            $steps[] = [
                'position' => count($steps) + 1,
                'starts_at_minute' => $elapsed,
                'reading_minutes' => $minutes,
                'article' => $article
            ];
            $elapsed += $minutes;
        }
        return ['total_count' => count($steps), 'total_minutes' => $elapsed, 'steps' => $steps];
    }
}
