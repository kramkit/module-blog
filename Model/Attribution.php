<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\ResourceConnection;

/** Keep one origin per cart line. Resolve invoice and refund amounts at report time. */
class Attribution
{
    public function __construct(
        private readonly Database $sql,
        private readonly ResourceConnection $resource,
        private readonly Settings $settings
    ) {
    }

    public function enabled(int $store): bool
    {
        return $this->settings->enabled($store) && (bool)$this->settings->value('attribution/enabled', $store);
    }

    public function window(int $store): int
    {
        return 3600 * max(1, min(168, (int)$this->settings->value('attribution/hours', $store)));
    }

    public function visit(int $store, int $post): void
    {
        $this->sql->db()->insertOnDuplicate($this->sql->table('click'), [
            'post_id' => $post, 'store_id' => $store, 'day' => gmdate('Y-m-d'), 'visits' => 1
        ], ['visits' => new \Zend_Db_Expr('visits + 1')]);
    }

    public function cart(int $store, int $post, int $line): void
    {
        if ($line <= 0 || $post <= 0) {
            return;
        }
        $this->sql->db()->insertOnDuplicate($this->sql->table('attribution'), [
            'quote_item_id' => $line, 'post_id' => $post, 'store_id' => $store, 'added_at' => gmdate('Y-m-d H:i:s')
        ], ['post_id', 'added_at']);
    }

    public function order(int $store, int $line, int $orderItem, int $order): void
    {
        if ($orderItem <= 0 || $line <= 0 || $order <= 0) {
            return;
        }
        $this->sql->db()->update($this->sql->table('attribution'), ['order_item_id' => $orderItem, 'order_id' => $order], [
            'store_id = ?' => $store, 'quote_item_id = ?' => $line, 'order_item_id IS NULL'
        ]);
    }

    public function prune(): void
    {
        $db = $this->sql->db();
        $db->delete($this->sql->table('attribution'), [
            'order_item_id IS NULL', 'added_at < ?' => gmdate('Y-m-d H:i:s', time() - 30 * 86400)
        ]);
        $db->delete($this->sql->table('attribution'), ['added_at < ?' => gmdate('Y-m-d H:i:s', time() - 366 * 86400)]);
        $db->delete($this->sql->table('click'), ['day < ?' => gmdate('Y-m-d', time() - 366 * 86400)]);
    }

    public function report(int $days): array
    {
        $since = gmdate('Y-m-d', time() - (max(1, min(365, $days)) - 1) * 86400);
        $db = $this->sql->db();
        $post = $this->sql->table('post');
        $visits = $this->sql->select('click', ['store_id', 'post_id', 'visits' => new \Zend_Db_Expr('SUM(visits)')])
            ->join(['p' => $post], 'p.id=click.post_id', ['title'])
            ->where('day >= ?', $since)->group(['click.store_id','click.post_id','p.title'])
            ->order('visits DESC')->limit(50);
        $item = $this->resource->getTableName('sales_order_item');
        $orders = $this->resource->getTableName('sales_order');
        $net = 'COALESCE(i.base_row_invoiced,0) - COALESCE(i.base_discount_invoiced,0)'
            . ' - COALESCE(i.base_amount_refunded,0) + COALESCE(i.base_discount_refunded,0)';
        $sales = $this->sql->select('attribution', ['store_id','post_id'])
            ->join(['p' => $post], 'p.id=attribution.post_id', ['title'])
            ->join(['o' => $orders], 'o.entity_id=attribution.order_id AND o.store_id=attribution.store_id', [
                'base_currency_code', 'orders' => new \Zend_Db_Expr('COUNT(DISTINCT o.entity_id)')
            ])
            ->join(['i' => $item], 'i.order_id=o.entity_id AND COALESCE(i.parent_item_id, i.item_id)=attribution.order_item_id', [
                'net' => new \Zend_Db_Expr("SUM($net)")
            ])->where('o.created_at >= ?', $since . ' 00:00:00')->where('o.state <> ?', 'canceled')
            ->where('i.qty_invoiced > 0')
            ->group(['attribution.store_id','attribution.post_id','p.title','o.base_currency_code'])
            ->order(['base_currency_code ASC', 'net DESC'])->limit(100);
        return ['visits' => $db->fetchAll($visits), 'sales' => $db->fetchAll($sales)];
    }
}
