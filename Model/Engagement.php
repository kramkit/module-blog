<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\Session\SessionManagerInterface;
use Magento\Framework\Exception\LocalizedException;

class Engagement
{
    public function __construct(private readonly Database $sql, private readonly SessionManagerInterface $session)
    {
    }

    public function count(int $id, bool $like): bool
    {
        $column = $like ? 'likes' : 'views';
        $key = 'kkblog_' . $column;
        $seen = (array)$this->session->getData($key);
        if (isset($seen[$id])) {
            return false;
        }
        $this->sql->db()->update($this->sql->table('post'),
            [$column => new \Zend_Db_Expr($column . ' + 1')], ['id = ?' => $id]);
        $seen[$id] = true;
        $this->session->setData($key, array_slice($seen, -500, null, true));
        return true;
    }

    public function checkComment(): void
    {
        if ((int)$this->session->getData('kkblog_last_comment') + 30 > time()) {
            throw new LocalizedException(__('Please wait 30 seconds between comments.'));
        }
        $this->session->setData('kkblog_last_comment', time());
    }
}
