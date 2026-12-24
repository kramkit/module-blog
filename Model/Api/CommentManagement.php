<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Api;

use KramKit\Blog\Api\CommentManagementInterface;
use KramKit\Blog\Api\Data\{Comment, CommentPage};
use KramKit\Blog\Model\{Database, Studio};
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\{InputException, NoSuchEntityException};

class CommentManagement implements CommentManagementInterface
{
    private const STATUSES = ['pending', 'approved', 'rejected'];

    public function __construct(
        private readonly Access $access,
        private readonly Validation $validation,
        private readonly Database $sql,
        private readonly Studio $studio
    ) {
    }

    public function listComments(
        int $page = 1,
        int $pageSize = 25,
        string $status = '',
        ?int $articleId = null,
        ?int $storeId = null
    ): CommentPage {
        $this->access->requireResource('moderate');
        $this->validation->page($page, $pageSize);
        $select = $this->select();
        if ($status !== '') {
            $this->validation->option($status, self::STATUSES);
            $select->where('comment.status = ?', $status);
        }
        if ($articleId !== null) {
            $this->validation->id($articleId);
            $select->where('comment.post_id = ?', $articleId);
        }
        if ($storeId !== null) {
            $this->validation->store($storeId);
            $select->where('comment.store_id = ?', $storeId);
        }
        $count = (clone $select)->reset(Select::COLUMNS)->columns(new \Zend_Db_Expr('COUNT(*)'));
        $total = (int)$this->sql->db()->fetchOne($count);
        $rows = $this->sql->db()->fetchAll($select->order('comment.id DESC')->limitPage($page, $pageSize));
        return new CommentPage(array_map($this->record(...), $rows), $total);
    }

    public function getComment(int $id): Comment
    {
        $this->access->requireResource('moderate');
        return $this->requireComment($id);
    }

    public function editComment(int $id, string $name, string $body): Comment
    {
        $this->access->requireResource('moderate');
        $this->validateText($name, $body);
        return $this->studio->transaction(function () use ($id, $name, $body): Comment {
            $this->requireComment($id, true);
            $this->studio->editComment($id, $name, $body);
            return $this->requireComment($id);
        });
    }

    public function moderateComment(int $id, string $status): Comment
    {
        $this->access->requireResource('moderate');
        $this->validation->option($status, self::STATUSES);
        return $this->studio->transaction(function () use ($id, $status): Comment {
            $this->requireComment($id, true);
            $this->studio->moderate($id, $status);
            return $this->requireComment($id);
        });
    }

    public function replyToComment(int $id, string $name, string $body): bool
    {
        $this->access->requireResource('moderate');
        $this->validateText($name, $body);
        $this->studio->transaction(function () use ($id, $name, $body): void {
            $this->requireComment($id, true);
            $this->studio->reply($id, $name, $body);
        });
        return true;
    }

    public function deleteComment(int $id): bool
    {
        $this->access->requireResource('moderate');
        $this->studio->transaction(function () use ($id): void {
            $this->requireComment($id, true);
            $this->studio->moderate($id, 'delete');
        });
        return true;
    }

    private function requireComment(int $id, bool $lock = false): Comment
    {
        $this->validation->id($id);
        $query = $this->select()->where('comment.id = ?', $id)->forUpdate($lock);
        $row = $this->sql->db()->fetchRow($query);
        return $row ? $this->record($row) : throw new NoSuchEntityException(__('The comment was not found.'));
    }

    private function select(): Select
    {
        return $this->sql->select('comment')->join(
            ['p' => $this->sql->table('post')],
            'comment.post_id = p.id',
            ['post_title' => 'title']
        );
    }

    private function record(array $row): Comment
    {
        return new Comment(
            (int)$row['id'], (int)$row['post_id'], (int)$row['store_id'], (int)$row['parent_id'],
            $row['name'], $row['body'], $row['status'], $row['created_at'], $row['post_title']
        );
    }

    private function validateText(string $name, string $body): void
    {
        if (!mb_check_encoding([$name, $body], 'UTF-8')) {
            throw new InputException(__('Use UTF-8 for the name and comment.'));
        }
    }
}
