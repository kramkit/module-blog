<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;

class Discussion
{
    public function __construct(private readonly Database $sql)
    {
    }

    public function queue(string $status, int $page, int $limit): array
    {
        $select = $this->sql->select('comment')->join(['p' => $this->sql->table('post')], 'comment.post_id = p.id',
            ['post_title' => 'title']);
        if ($status !== '') {
            $select->where('comment.status = ?', $status);
        }
        $count = (clone $select)->reset(Select::COLUMNS)->columns(new \Zend_Db_Expr('COUNT(*)'));
        return [
            'total' => (int)$this->sql->db()->fetchOne($count),
            'items' => $this->sql->db()->fetchAll($select->order('comment.id DESC')->limitPage(max(1, $page), min(200, $limit)))
        ];
    }

    public function approved(int $postId, int $store): array
    {
        $select = $this->sql->select('comment')->where('post_id = ?', $postId)
            ->where('store_id = ?', $store)->where('status = ?', 'approved')->order('id ASC');
        $tree = [];
        foreach ($this->sql->db()->fetchAll($select) as $item) {
            if (!$item['parent_id'] || isset($tree[$item['parent_id']])) {
                $tree[$item['id']] = $item;
            }
        }
        return array_values($tree);
    }

    public function submit(int $postId, int $store, int $parent, string $name, string $body): void
    {
        if ($parent) {
            $item = $this->get($parent);
            if ((int)$item['post_id'] !== $postId || (int)$item['store_id'] !== $store || $item['status'] !== 'approved') {
                throw new LocalizedException(__('Select a published comment on this article.'));
            }
        }
        $this->insert($postId, $store, $parent, $name, $body, 'pending');
    }

    public function reply(int $id, string $name, string $body): void
    {
        $item = $this->get($id);
        if ($item['status'] !== 'approved') {
            throw new LocalizedException(__('Approve the original comment before replying.'));
        }
        $this->insert((int)$item['post_id'], (int)$item['store_id'], $id, $name, $body, 'approved');
    }

    public function edit(int $id, string $name, string $body): void
    {
        $this->get($id);
        $this->sql->db()->update($this->sql->table('comment'), $this->fields($name, $body), ['id = ?' => $id]);
    }

    public function moderate(int $id, string $status): void
    {
        $this->get($id);
        $db = $this->sql->db();
        $table = $this->sql->table('comment');
        if ($status === 'delete') {
            if ($db->fetchOne($this->sql->select('comment', 'id')->where('parent_id = ?', $id))) {
                throw new LocalizedException(__('Remove the replies first, or reject this comment to hide its thread.'));
            }
            $db->delete($table, ['id = ?' => $id]);
        } elseif (in_array($status, ['pending','approved','rejected'], true)) {
            $db->update($table, ['status' => $status], ['id = ?' => $id]);
        } else {
            throw new LocalizedException(__('Choose an available moderation action.'));
        }
    }

    private function get(int $id): array
    {
        $row = $this->sql->db()->fetchRow($this->sql->select('comment')->where('id = ?', $id));
        if (!$row) {
            throw new LocalizedException(__('This comment is unavailable.'));
        }
        return $row;
    }

    private function insert(int $postId, int $store, int $parent, string $name, string $body, string $status): void
    {
        $this->sql->db()->insert($this->sql->table('comment'), $this->fields($name, $body) + [
            'post_id' => $postId, 'store_id' => $store, 'parent_id' => $parent,
            'status' => $status, 'created_at' => gmdate('Y-m-d H:i:s')
        ]);
    }

    private function fields(string $name, string $body): array
    {
        $name = trim($name);
        $body = trim($body);
        if ($name === '' || $body === '' || mb_strlen($name) > 100 || mb_strlen($body) > 4000) {
            throw new LocalizedException(__('Enter a name of up to 100 characters and a comment of up to 4,000 characters.'));
        }
        return compact('name', 'body');
    }
}
