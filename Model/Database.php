<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;

class Database
{
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function db(): AdapterInterface
    {
        return $this->resource->getConnection();
    }

    public function table(string $name): string
    {
        return $this->resource->getTableName('kramkit_blog_' . $name);
    }

    public function select(string $name, string|array $columns = '*'): Select
    {
        return $this->db()->select()->from([$name => $this->table($name)], $columns);
    }

    public function transaction(callable $work): mixed
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }
}
