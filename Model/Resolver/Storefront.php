<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Resolver;

use KramKit\Blog\Model\{Library, Links, Settings};
use Magento\Authorization\Model\UserContextInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Exception\{GraphQlAuthorizationException, GraphQlInputException};
use Magento\Store\Model\StoreManagerInterface;

class Storefront
{
    public function __construct(
        private readonly Library $library,
        private readonly Links $links,
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores,
        private readonly CustomerRepositoryInterface $customers
    ) {
    }

    /** @param \Magento\GraphQl\Model\Query\ContextInterface $context */
    public function scope($context, bool $loadTerms = true): ?array
    {
        $store = (int)$this->stores->getStore()->getId();
        if (!$store || !$this->settings->enabled($store)) {
            return null;
        }
        $group = GroupInterface::NOT_LOGGED_IN_ID;
        if ($context->getUserType() === UserContextInterface::USER_TYPE_CUSTOMER
            && $context->getExtensionAttributes()->getIsCustomer()
        ) {
            try {
                $group = (int)$this->customers->getById((int)$context->getUserId())->getGroupId();
            } catch (NoSuchEntityException) {
                throw new GraphQlAuthorizationException(__('The customer could not be authenticated.'));
            }
        }
        $terms = $loadTerms ? array_column($this->library->terms(null, $store, $group), null, 'id') : [];
        return ['store' => $store, 'group' => $group, 'terms' => $terms];
    }

    public function visible(array $scope): Select
    {
        return $this->library->visible($scope['store'], $scope['group']);
    }

    public function terms(array $scope): array
    {
        return array_map(fn(array $term): array => $this->term($term, $scope), array_values($scope['terms']));
    }

    public function term(array $term, array $scope): array
    {
        return [
            'id' => $term['id'], 'slug' => $term['slug'], 'kind' => $term['kind'], 'name' => $term['name'],
            'url' => $this->links->term($term), 'description' => $term['description'],
            'parent_id' => isset($scope['terms'][$term['parent_id']]) ? $term['parent_id'] : null,
            'image_url' => $this->links->image($term['image']), 'link' => $term['link'],
            'meta_title' => $term['meta_title'], 'meta_description' => $term['meta_description'],
            'position' => $term['position']
        ];
    }

    public function summary(array $post): array
    {
        return [
            'id' => $post['id'], 'title' => $post['title'], 'slug' => $post['slug'], 'url' => $this->links->post($post),
            'excerpt' => $post['excerpt'], 'image_url' => $this->links->image($post['image']),
            'image_alt' => $post['image_alt'], 'published_at' => $this->date($post['publish_at']),
            'series_part' => $post['part']
        ];
    }

    public function article(array $post, array $scope): array
    {
        $ids = [...$post['authors'], ...$post['categories'], ...$post['tags'], ...$post['series']];
        $terms = array_intersect_key($scope['terms'], array_flip($ids));
        return $this->summary($post) + [
            'body_html' => $post['body'] ?? '', 'featured' => (bool)$post['featured'],
            'updated_at' => $this->date($post['updated_at']), 'reading_minutes' => $post['minutes'],
            'terms' => array_map(fn(array $term): array => $this->term($term, $scope), array_values($terms)),
            'canonical_url' => ($post['canonical'] ?? '') ?: $this->links->post($post),
            'meta_title' => $post['meta_title'] ?? '', 'meta_description' => $post['meta_description'] ?? '',
            'noindex' => (bool)$post['noindex'], 'comments_open' => $this->flag('comments', $scope) && $post['allow_comments'],
            'post' => $post, 'scope' => $scope
        ];
    }

    public function flag(string $key, array $scope): bool
    {
        return (bool)$this->settings->value('reading/' . $key, $scope['store']);
    }

    public function date(string $date): string
    {
        return str_replace(' ', 'T', $date) . 'Z';
    }

    public function pagination(array $args, int $default = 12, int $max = 48): array
    {
        $page = $args['page'] ?? 1;
        $limit = $args['page_size'] ?? $default;
        if ($page < 1 || $page > 1000000 || $limit < 1 || $limit > $max) {
            throw new GraphQlInputException(__('Use a page from 1 to 1,000,000 and a page size from 1 to %1.', $max));
        }
        return [$page, $limit];
    }

    public function slug(string $slug): void
    {
        if (strlen($slug) > 180 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new GraphQlInputException(__('Use a URL key with lowercase letters, digits and single hyphens.'));
        }
    }

    public function result(array $items, int $total, int $page, int $limit): array
    {
        return ['total_count' => $total, 'items' => $items, 'page_info' => [
            'current_page' => $page, 'page_size' => $limit, 'total_pages' => (int)ceil($total / $limit)
        ]];
    }
}
