<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Api;

use KramKit\Blog\Api\ArticleManagementInterface;
use KramKit\Blog\Api\Data\{Article, ArticlePage, Revision};
use KramKit\Blog\Model\{Database, Studio};
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\Exception\{InputException, NoSuchEntityException};
use Magento\Framework\Webapi\Exception as WebapiException;

class ArticleManagement implements ArticleManagementInterface
{
    public function __construct(
        private readonly Access $access,
        private readonly Validation $validation,
        private readonly Studio $studio,
        private readonly Database $sql,
        private readonly DataObjectHelper $objects
    ) {
    }

    public function listArticles(
        int $page = 1,
        int $pageSize = 25,
        string $status = '',
        string $search = '',
        ?int $storeId = null,
        ?int $termId = null
    ): ArticlePage {
        $this->access->requireResource('studio');
        $this->validation->page($page, $pageSize);
        if ($status !== '') {
            $this->validation->option($status, [
                'draft', 'review', 'published', 'archived', 'live', 'scheduled', 'expired', 'expiring', 'due'
            ]);
        }
        if (!mb_check_encoding($search, 'UTF-8') || mb_strlen($search) > 120) {
            throw new InputException(__('Use up to 120 search characters.'));
        }
        if ($storeId !== null) {
            $this->validation->store($storeId);
        }
        if ($termId !== null) {
            $this->validation->id($termId);
        }
        $result = $this->studio->posts(
            ['status' => $status, 'q' => $search, 'store_id' => $storeId, 'term_id' => $termId],
            $page,
            $pageSize
        );
        return new ArticlePage(array_map($this->record(...), $result['items']), $result['total']);
    }

    public function getArticle(int $id): Article
    {
        $this->access->requireResource('studio');
        return $this->record($this->requirePost($id));
    }

    public function createArticle(Article $article): Article
    {
        $this->access->requireResource('studio');
        if ($article->getId() || $article->getVersion()) {
            throw new InputException(__('Omit the article ID and version when creating an article.'));
        }
        $fields = $this->changes($article);
        $this->access->requirePublishing(null, $fields);
        return $this->studio->transaction(function () use ($fields): Article {
            $id = $this->studio->save($fields, $this->access->actor());
            return $this->record($this->requirePost($id));
        });
    }

    public function updateArticle(int $id, Article $article): Article
    {
        $this->access->requireResource('studio');
        $version = $article->getVersion();
        if ($version === null || ($article->getId() !== null && $article->getId() !== $id)) {
            throw new InputException(__('Use the current version and the same article ID as the URL.'));
        }
        return $this->studio->transaction(function () use ($id, $version, $article): Article {
            $current = $this->lock($id, $version);
            return $this->replace($current, array_replace($current, $this->changes($article)));
        });
    }

    public function deleteArticle(int $id, int $version): bool
    {
        $this->access->requireResource('delete');
        $this->studio->transaction(function () use ($id, $version): void {
            $current = $this->lock($id, $version);
            $this->access->requirePublishing($current);
            $this->studio->delete($id, $version);
        });
        return true;
    }

    public function listRevisions(int $id, int $page = 1, int $pageSize = 25): array
    {
        $this->access->requireResource('studio');
        $this->validation->page($page, $pageSize);
        $this->requirePost($id);
        $query = $this->sql->select('revision', [
            'version', 'actor', 'created_at',
            'title' => new \Zend_Db_Expr("JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.title'))"),
            'status' => new \Zend_Db_Expr("JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.status'))")
        ])->where('post_id = ?', $id)->order('version DESC')->limitPage($page, $pageSize);
        return array_map(static fn(array $row): Revision => new Revision(
            (int)$row['version'],
            $row['actor'],
            $row['created_at'],
            $row['title'] ?? '',
            $row['status'] ?? ''
        ), $this->sql->db()->fetchAll($query));
    }

    public function getRevision(int $id, int $revision): Article
    {
        $this->access->requireResource('studio');
        $this->requirePost($id);
        return $this->record($this->snapshot($id, $revision));
    }

    public function restoreRevision(int $id, int $revision, int $version): Article
    {
        $this->access->requireResource('studio');
        return $this->studio->transaction(function () use ($id, $revision, $version): Article {
            $current = $this->lock($id, $version);
            return $this->replace($current, $this->snapshot($id, $revision));
        });
    }

    private function replace(array $current, array $proposed): Article
    {
        $this->access->requirePublishing($current, $proposed);
        $proposed['id'] = $current['id'];
        $proposed['version'] = $current['version'];
        $this->studio->save($proposed, $this->access->actor());
        return $this->record($this->requirePost($current['id']));
    }

    private function lock(int $id, int $version): array
    {
        $this->validation->id($id);
        $this->validation->id($version);
        $query = $this->sql->select('post', ['version'])->where('id = ?', $id)->forUpdate();
        $row = $this->sql->db()->fetchRow($query);
        if (!$row) {
            throw new NoSuchEntityException(__('The article was not found.'));
        }
        if ($version !== (int)$row['version']) {
            throw new WebapiException(__('The article changed. Fetch the latest version and retry.'), 0, 409);
        }
        return $this->requirePost($id);
    }

    private function requirePost(int $id): array
    {
        $this->validation->id($id);
        return $this->studio->post($id) ?? throw new NoSuchEntityException(__('The article was not found.'));
    }

    private function snapshot(int $id, int $revision): array
    {
        $this->validation->id($revision);
        return $this->studio->revision($id, $revision)
            ?? throw new NoSuchEntityException(__('The revision was not found.'));
    }

    private function record(array $row): Article
    {
        $result = new Article();
        $this->objects->populateWithArray($result, $row, Article::class);
        return $result->withStatistics($row['created_at'], $row['updated_at'], $row['views'], $row['likes']);
    }

    private function changes(Article $article): array
    {
        $data = $article->__toArray();
        unset($data['id'], $data['version'], $data['created_at'], $data['updated_at'], $data['views'], $data['likes']);
        return array_filter($data, static fn(mixed $value): bool => $value !== null);
    }
}
