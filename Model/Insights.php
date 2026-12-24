<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Select;

/** Assess live articles from editorial data without tracking individual visitors. */
class Insights
{
    public function __construct(
        private readonly Library $library,
        private readonly Database $sql,
        private readonly ResourceConnection $resource
    ) {
    }

    /** Campaign status for store operators. Subscriber addresses never leave the delivery service. */
    public function mail(): array
    {
        $db = $this->sql->db();
        $audience = $this->sql->select('subscriber', [
            'store_id', 'confirmed' => new \Zend_Db_Expr('SUM(confirmed_at IS NOT NULL)'),
            'pending' => new \Zend_Db_Expr('SUM(confirmed_at IS NULL AND confirm_expires > UTC_TIMESTAMP())')
        ])->group('store_id');
        $jobs = $this->sql->select('campaign', [
            'store_id', 'post_id', 'opened_at', 'closed_at', 'accepted', 'failed', 'retry_at'
        ])->join(['p' => $this->sql->table('post')], 'campaign.post_id = p.id', ['title'])
            ->order('campaign.id DESC')->limit(20);
        return ['audience' => $db->fetchAll($audience), 'campaigns' => $db->fetchAll($jobs)];
    }

    public function report(int $page, string $view, bool $catalogAccess): array
    {
        $base = $this->library->filtered(['status' => 'live']);
        $db = $this->sql->db();
        $now = gmdate('Y-m-d H:i:s');
        $totals = $db->fetchRow((clone $base)->reset(Select::COLUMNS)->columns([
            'posts' => new \Zend_Db_Expr('COUNT(*)'),
            'views' => new \Zend_Db_Expr('SUM(post.views)'),
            'likes' => new \Zend_Db_Expr('SUM(post.likes)'),
            'due' => new \Zend_Db_Expr($db->quoteInto('SUM(post.review_at <= ?)', $now))
        ]));
        $productLinks = $this->sql->select('product', 'post_id')->distinct();
        $totals['linked'] = $this->library->count((clone $base)->where('post.id IN ?', $productLinks));
        $approved = $this->sql->select('comment', ['post_id', 'amount' => new \Zend_Db_Expr('COUNT(*)')])
            ->where('status = ?', 'approved')->group('post_id');
        $select = $base->joinLeft(['discussion' => $approved], 'post.id = discussion.post_id', ['amount']);
        switch ($view) {
            case 'due':
                $select->where('post.review_at <= ?', $now)->order('post.review_at ASC');
                break;
            case 'unlinked':
                $select->where('post.id NOT IN ?', $productLinks);
                break;
            case 'likes':
                $select->order('post.likes DESC');
                break;
            case 'comments':
                $select->order('discussion.amount DESC');
                break;
        }
        $result = $this->library->page($select, 'popular', $page, 25, false);
        $skus = [];
        foreach ($result['items'] as $item) {
            array_push($skus, ...$item['skus']);
        }
        $exists = [];
        if ($skus && $catalogAccess) {
            $products = $db->select()->from($this->resource->getTableName('catalog_product_entity'), 'sku')
                ->where('sku IN (?)', array_unique($skus));
            $exists = array_map('mb_strtolower', $db->fetchCol($products));
        }
        foreach ($result['items'] as &$post) {
            $issues = [];
            if ($post['review_at'] && $post['review_at'] <= $now) {
                $issues[] = __('Review the article for accuracy.');
            }
            if ($post['expire_at'] && $post['expire_at'] <= gmdate('Y-m-d H:i:s', time() + 604800)) {
                $issues[] = __('Publication ends within seven days.');
            }
            if ($catalogAccess) {
                foreach ($post['skus'] as $sku) {
                    if (!in_array(mb_strtolower($sku), $exists, true)) {
                        $issues[] = __('Check missing SKU %1.', $sku);
                    }
                }
            }
            if (!$post['authors']) {
                $issues[] = __('Add a byline.');
            }
            if (!$post['categories'] && !$post['tags']) {
                $issues[] = __('Add a category or tag for discovery.');
            }
            if (($post['image'] !== '' && $post['image_alt'] === '') || str_contains($post['body'], ' alt=""')) {
                $issues[] = __('Check alternative text for informative images.');
            }
            if (!$post['noindex'] && !$post['meta_description'] && !$post['excerpt']) {
                $issues[] = __('Write a search summary.');
            }
            $post['issues'] = $issues;
        }
        unset($post);
        return ['totals' => $totals] + $result;
    }
}
