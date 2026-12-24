<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Api;

use Magento\Framework\Exception\InputException;
use Magento\Store\Model\StoreManagerInterface;

class Validation
{
    public function __construct(private readonly StoreManagerInterface $stores)
    {
    }

    public function page(int $page, int $pageSize): void
    {
        if ($page < 1 || $page > 1000000 || $pageSize < 1 || $pageSize > 100) {
            throw new InputException(__('Use a page from 1 to 1,000,000 and a page size from 1 to 100.'));
        }
    }

    public function id(int $id): void
    {
        if ($id < 1 || $id > 4294967295) {
            throw new InputException(__('Use a positive record identifier.'));
        }
    }

    public function store(int $id): void
    {
        if ($id < 0 || !isset($this->stores->getStores(true)[$id])) {
            throw new InputException(__('Select an existing store view.'));
        }
    }

    public function option(string $value, array $choices): void
    {
        if (!in_array($value, $choices, true)) {
            throw new InputException(__('Use one of these values: %1.', implode(', ', $choices)));
        }
    }
}
