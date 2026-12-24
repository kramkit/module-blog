<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Widget;

use KramKit\Blog\Model\ReadingPath;

final class Options
{
    public const FIELDS = ['title', 'selection', 'term_id', 'article_id', 'article_ids', 'limit'];

    private function __construct(
        public readonly Type $type,
        public readonly string $title,
        public readonly string $selection,
        public readonly int $termId,
        public readonly int $articleId,
        public readonly array $articleIds,
        public readonly int $limit
    ) {
    }

    public static function from(Type $type, array $input): ?self
    {
        $raw = [];
        foreach (self::FIELDS as $key) {
            $value = $input[$key] ?? '';
            if (!is_string($value) && !is_int($value)) {
                return null;
            }
            $raw[$key] = trim((string)$value);
        }
        if (!mb_check_encoding($raw['title'], 'UTF-8')) {
            return null;
        }
        $title = mb_substr($raw['title'], 0, 100);
        $term = $type->usesTerm() ? self::id($raw['term_id']) : 0;
        $article = match ($type) {
            Type::Hero, Type::Shop => self::id($raw['article_id']),
            default => 0
        };
        $ids = $type === Type::Curated ? ReadingPath::ids($raw['article_ids']) : [];
        if ($term === null || $article === null || ($type === Type::Shop && !$article)
            || ($type === Type::Curated && !$ids)
            || (in_array($type, [Type::Series, Type::Author], true) && !$term)
        ) {
            return null;
        }

        $choices = match ($type) {
            Type::Hero => ['featured', 'latest'],
            Type::Headlines => ['latest', 'popular'],
            default => ['']
        };
        $selection = $raw['selection'] === '' || $choices === [''] ? $choices[0] : $raw['selection'];
        if (!in_array($selection, $choices, true)) {
            return null;
        }

        [$default, $max] = $type->limits();
        $limit = $raw['limit'] === '' || $max === 1 ? $default : self::id($raw['limit']);
        if (!$limit || $limit > $max) {
            return null;
        }

        return new self($type, $title, $selection, $term, $article, $ids, $limit);
    }

    public function query(): array
    {
        return ['widget' => $this->type->value] + array_filter([
            'title' => $this->title,
            'selection' => $this->selection,
            'term_id' => $this->termId,
            'article_id' => $this->articleId,
            'article_ids' => implode(',', $this->articleIds),
            'limit' => $this->type->limits()[1] > 1 ? $this->limit : 0
        ], static fn (int|string $value): bool => $value !== '' && $value !== 0);
    }

    private static function id(string $value): ?int
    {
        if ($value === '') {
            return 0;
        }
        return preg_match('/^[0-9]{1,10}$/D', $value) && (int)$value <= 2147483647 ? (int)$value : null;
    }
}
