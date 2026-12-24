<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\Database;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class LikeArticle implements ResolverInterface
{
    public function __construct(private readonly ActionArticle $articles, private readonly Database $sql)
    {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $id = $args['article_id'];
        $scope = $this->articles->scope($context, $id);
        return $this->sql->transaction(function () use ($id, $scope): array {
            $article = $this->articles->lock($id, $scope);
            if (!$this->articles->enabled('engagement', $scope)) {
                throw new GraphQlInputException(__('Likes are unavailable in this store view.'));
            }

            $db = $this->sql->db();
            $liked = $this->sql->select('customer_like', 'customer_id')
                ->where('post_id = ?', $id)->where('customer_id = ?', $scope['customer'])->forUpdate();
            $count = (int)$article['likes'];
            if ($db->fetchOne($liked)) {
                return ['added' => false, 'like_count' => $count];
            }

            $db->insert($this->sql->table('customer_like'), ['post_id' => $id, 'customer_id' => $scope['customer']]);
            $db->update($this->sql->table('post'), ['likes' => ++$count], ['id = ?' => $id]);
            return ['added' => true, 'like_count' => $count];
        });
    }
}
