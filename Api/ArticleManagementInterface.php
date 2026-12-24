<?php
declare(strict_types=1);

namespace KramKit\Blog\Api;

use KramKit\Blog\Api\Data\Article;
use KramKit\Blog\Api\Data\ArticlePage;

/** @api */
interface ArticleManagementInterface
{
    /**
     * @param int $page
     * @param int $pageSize
     * @param string $status
     * @param string $search
     * @param int|null $storeId
     * @param int|null $termId
     * @return \KramKit\Blog\Api\Data\ArticlePage
     */
    public function listArticles(
        int $page = 1,
        int $pageSize = 25,
        string $status = '',
        string $search = '',
        ?int $storeId = null,
        ?int $termId = null
    ): ArticlePage;

    /**
     * @param int $id
     * @return \KramKit\Blog\Api\Data\Article
     */
    public function getArticle(int $id): Article;

    /**
     * @param \KramKit\Blog\Api\Data\Article $article
     * @return \KramKit\Blog\Api\Data\Article
     */
    public function createArticle(Article $article): Article;

    /**
     * @param int $id
     * @param \KramKit\Blog\Api\Data\Article $article
     * @return \KramKit\Blog\Api\Data\Article
     */
    public function updateArticle(int $id, Article $article): Article;

    /**
     * @param int $id
     * @param int $version
     * @return bool
     */
    public function deleteArticle(int $id, int $version): bool;

    /**
     * @param int $id
     * @param int $page
     * @param int $pageSize
     * @return \KramKit\Blog\Api\Data\Revision[]
     */
    public function listRevisions(int $id, int $page = 1, int $pageSize = 25): array;

    /**
     * @param int $id
     * @param int $revision
     * @return \KramKit\Blog\Api\Data\Article
     */
    public function getRevision(int $id, int $revision): Article;

    /**
     * @param int $id
     * @param int $revision
     * @param int $version
     * @return \KramKit\Blog\Api\Data\Article
     */
    public function restoreRevision(int $id, int $revision, int $version): Article;
}
