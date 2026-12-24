<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\{Database, Library, Settings};
use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Exception\{
    GraphQlAuthorizationException, GraphQlInputException, GraphQlNoSuchEntityException
};
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Store\Model\StoreManagerInterface;

class ActionArticle
{
    public function __construct(
        private readonly Database $sql,
        private readonly Library $library,
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores,
        private readonly CustomerRepositoryInterface $customers
    ) {
    }

    public function scope(ContextInterface $context, int $articleId): array
    {
        $customer = (int)$context->getUserId();
        if ($context->getUserType() !== UserContextInterface::USER_TYPE_CUSTOMER
            || !$context->getExtensionAttributes()?->getIsCustomer() || $customer < 1
        ) {
            throw new GraphQlAuthorizationException(__('Sign in as a customer to use this action.'));
        }
        if ($articleId < 1) {
            throw new GraphQlInputException(__('Use a positive article ID.'));
        }
        $store = (int)$this->stores->getStore()->getId();
        if (!$store || !$this->settings->enabled($store)) {
            throw new GraphQlNoSuchEntityException(__('This blog article is unavailable.'));
        }
        try {
            $group = (int)$this->customers->getById($customer)->getGroupId();
        } catch (NoSuchEntityException) {
            throw new GraphQlAuthorizationException(__('The customer could not be authenticated.'));
        }

        return ['store' => $store, 'group' => $group, 'customer' => $customer];
    }

    /** Lock the visible article for the duration of a reader write. */
    public function lock(int $articleId, array $scope): array
    {
        $query = $this->library->visible($scope['store'], $scope['group'])
            ->reset(Select::COLUMNS)->columns(['allow_comments', 'likes'])
            ->where('post.id = ?', $articleId)->forUpdate();
        $article = $this->sql->db()->fetchRow($query);
        if (!$article) {
            throw new GraphQlNoSuchEntityException(__('This blog article is unavailable.'));
        }
        return $article;
    }

    public function enabled(string $feature, array $scope): bool
    {
        return (bool)$this->settings->value('reading/' . $feature, $scope['store']);
    }
}
