<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\{Database, Discussion};
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\Phrase;

class SubmitComment implements ResolverInterface
{
    private const COMMENT_INTERVAL = 30;

    public function __construct(
        private readonly ActionArticle $articles,
        private readonly Database $sql,
        private readonly Discussion $discussion
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $input = $args['input'];
        $id = $input['article_id'];
        $scope = $this->articles->scope($context, $id);
        $parent = $input['parent_id'] ?? 0;
        if ($parent < 1 && isset($input['parent_id'])) {
            throw new GraphQlInputException(__('Use a positive parent comment ID for a reply.'));
        }
        if (!mb_check_encoding([$input['name'], $input['body']], 'UTF-8')) {
            throw new GraphQlInputException(__('Use UTF-8 for the name and comment.'));
        }

        $this->sql->transaction(function () use ($id, $scope, $parent, $input): void {
            $article = $this->articles->lock($id, $scope);
            if (!$article['allow_comments'] || !$this->articles->enabled('comments', $scope)) {
                throw new GraphQlInputException(__('Comments are closed for this article.'));
            }

            $this->lockThread($id, $scope['store'], $parent);
            $now = $this->lockCooldown($scope['customer']);
            try {
                $this->discussion->submit($id, $scope['store'], $parent, $input['name'], $input['body']);
            } catch (LocalizedException $error) {
                throw new GraphQlInputException(new Phrase($error->getRawMessage(), $error->getParameters()), $error);
            }
            $this->sql->db()->update($this->sql->table('customer_comment_rate'),
                ['submitted_at' => $now], ['customer_id = ?' => $scope['customer']]);
        });

        return ['status' => 'PENDING'];
    }

    private function lockThread(int $article, int $store, int $parent): void
    {
        while ($parent > 0) {
            $query = $this->sql->select('comment', 'parent_id')->where('id = ?', $parent)
                ->where('post_id = ?', $article)->where('store_id = ?', $store)
                ->where('status = ?', 'approved')->forUpdate();
            $ancestor = $this->sql->db()->fetchOne($query);
            if ($ancestor === false || (int)$ancestor >= $parent) {
                throw new GraphQlInputException(__('Select a published comment on this article.'));
            }
            $parent = (int)$ancestor;
        }
    }

    private function lockCooldown(int $customer): string
    {
        $db = $this->sql->db();
        $db->insertOnDuplicate($this->sql->table('customer_comment_rate'), [
            'customer_id' => $customer, 'submitted_at' => '1970-01-01 00:00:00'
        ], ['customer_id']);
        $query = $this->sql->select('customer_comment_rate', 'submitted_at')
            ->where('customer_id = ?', $customer)->forUpdate();
        $previous = $db->fetchOne($query);
        $now = time();
        if ($previous > gmdate('Y-m-d H:i:s', $now - self::COMMENT_INTERVAL)) {
            throw new GraphQlInputException(__('Please wait 30 seconds between comments.'));
        }
        return gmdate('Y-m-d H:i:s', $now);
    }
}
