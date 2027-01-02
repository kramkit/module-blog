<?php
declare(strict_types=1);

namespace KramKit\Blog\Test;

use KramKit\Blog\Model\Catalog;
use KramKit\Blog\Model\Content;
use KramKit\Blog\Model\Database;
use KramKit\Blog\Model\Library;
use KramKit\Blog\Model\Merchandising\Keywords;
use KramKit\Blog\Model\Merchandising\Matches;
use KramKit\Blog\Model\Settings;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

final class CategoryBranchTest extends TestCase
{
    public function testWalkKeepsBreadthFirstOrderAndVisitsEachCategoryOnce(): void
    {
        $database = $this->createStub(Database::class);
        $matches = new Matches(
            $this->createStub(Catalog::class),
            new Keywords(),
            $database,
            $this->createStub(Settings::class),
            $this->createStub(StoreManagerInterface::class)
        );
        $library = new Library($database, new Content(), $matches);
        $terms = [
            ['id' => 4, 'parent_id' => 2],
            ['id' => 2, 'parent_id' => 1],
            ['id' => 3, 'parent_id' => 1],
            ['id' => 5, 'parent_id' => 3],
            ['id' => 2, 'parent_id' => 1],
            ['id' => 1, 'parent_id' => 5],
            ['id' => 6, 'parent_id' => 0],
        ];

        self::assertSame([1, 2, 3, 4, 5], $library->branch(['id' => 1, 'kind' => 'category'], $terms));
    }
}
