<?php
declare(strict_types=1);

namespace KramKit\Blog\Api\Data;

/** @api */
class TermPage
{
    /**
     * @param \KramKit\Blog\Api\Data\Term[] $items
     * @param int $totalCount
     */
    public function __construct(
        private readonly array $items,
        private readonly int $totalCount
    ) {
    }

    /** @return \KramKit\Blog\Api\Data\Term[] */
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
