<?php
declare(strict_types=1);

namespace KramKit\Blog\Api\Data;

/** @api */
class ArticlePage
{
    /**
     * @param \KramKit\Blog\Api\Data\Article[] $items
     * @param int $totalCount
     */
    public function __construct(
        private readonly array $items,
        private readonly int $totalCount
    ) {
    }

    /** @return \KramKit\Blog\Api\Data\Article[] */
    public function getItems(): array
    {
        return $this->items;
    }

    /** @return int */
    public function getTotalCount(): int
    {
        return $this->totalCount;
    }
}
