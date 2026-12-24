<?php
declare(strict_types=1);

namespace KramKit\Blog\Setup\Patch\Data;

use KramKit\Blog\Model\{Content, Database};
use Magento\Framework\Setup\Patch\{DataPatchInterface, NonTransactionableInterface};

/** Process published and draft articles in bounded batches without changing their versions. */
class ReadingInfo implements DataPatchInterface, NonTransactionableInterface
{
    public function __construct(private readonly Database $sql, private readonly Content $content)
    {
    }

    public function apply(): self
    {
        $db = $this->sql->db();
        $last = 0;
        do {
            $rows = $db->fetchAll($this->sql->select('post', ['id','version','body'])
                ->where('reading_minutes = 0')->where('id > ?', $last)->order('id ASC')->limit(20));
            foreach ($rows as $row) {
                $last = (int)$row['id'];
                $db->update($this->sql->table('post'), $this->content->readingInfo($row['body']), [
                    'id = ?' => $last, 'version = ?' => $row['version'], 'reading_minutes = ?' => 0
                ]);
            }
        } while ($rows);
        return $this;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
