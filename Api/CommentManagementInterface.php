<?php
declare(strict_types=1);

namespace KramKit\Blog\Api;

use KramKit\Blog\Api\Data\Comment;
use KramKit\Blog\Api\Data\CommentPage;

/** @api */
interface CommentManagementInterface
{
    /**
     * @param int $page
     * @param int $pageSize
     * @param string $status
     * @param int|null $articleId
     * @param int|null $storeId
     * @return \KramKit\Blog\Api\Data\CommentPage
     */
    public function listComments(
        int $page = 1,
        int $pageSize = 25,
        string $status = '',
        ?int $articleId = null,
        ?int $storeId = null
    ): CommentPage;

    /**
     * @param int $id
     * @return \KramKit\Blog\Api\Data\Comment
     */
    public function getComment(int $id): Comment;

    /**
     * @param int $id
     * @param string $name
     * @param string $body
     * @return \KramKit\Blog\Api\Data\Comment
     */
    public function editComment(int $id, string $name, string $body): Comment;

    /**
     * @param int $id
     * @param string $status
     * @return \KramKit\Blog\Api\Data\Comment
     */
    public function moderateComment(int $id, string $status): Comment;

    /**
     * @param int $id
     * @param string $name
     * @param string $body
     * @return bool
     */
    public function replyToComment(int $id, string $name, string $body): bool;

    /**
     * @param int $id
     * @return bool
     */
    public function deleteComment(int $id): bool;
}
