<?php
declare(strict_types=1);

namespace KramKit\Blog\Block\Adminhtml;

use KramKit\Blog\Model\Adminhtml\Fields;
use KramKit\Blog\Model\Content;
use KramKit\Blog\Model\Links;
use KramKit\Blog\Model\Studio as Repository;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory as GroupCollectionFactory;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Phrase;
use Magento\Store\Model\StoreManagerInterface;

class Studio extends Template
{
    public const PAGE_SIZE = 25;

    private array $termCache = [];

    public function __construct(
        Context $context,
        private readonly Repository $studio,
        private readonly \KramKit\Blog\Model\Insights $insights,
        private readonly \KramKit\Blog\Model\AssistantSettings $assistantSettings,
        private readonly \KramKit\Blog\Model\Attribution $attribution,
        private readonly Content $content,
        private readonly Links $links,
        private readonly StoreManagerInterface $stores,
        private readonly GroupCollectionFactory $groups,
        private readonly DataPersistorInterface $persistor,
        private readonly AuthSession $authSession,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function assistantHost(): string
    {
        return $this->can('assistant') ? $this->assistantSettings->providerHost() : '';
    }

    public function assistantCoverAvailable(): bool
    {
        return $this->can('assistant') && $this->assistantSettings->coverEndpoint() !== ''
            && $this->assistantSettings->coverModel() !== '';
    }

    public function can(string $resource): bool
    {
        return $this->getAuthorization()->isAllowed('KramKit_Blog::' . $resource);
    }

    public function url(string $route, array $params = []): string
    {
        return $this->getUrl('kkblog/' . $route, $params);
    }

    public function formKey(): string
    {
        return $this->getFormKey();
    }

    public function escapeFormValue(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public function param(string $name, string $default = ''): string
    {
        $value = $this->getRequest()->getParam($name, $default);
        return is_scalar($value) ? (string) $value : $default;
    }

    public function pageNumber(): int
    {
        return min(100000, max(1, (int) $this->param('p', '1')));
    }

    public function section(): string
    {
        $controller = $this->getRequest()->getControllerName();
        if ($controller === 'studio' && in_array($this->getRequest()->getActionName(), ['calendar', 'insights'], true)) {
            return $this->getRequest()->getActionName();
        }
        return $controller === 'post' ? 'studio' : $controller;
    }

    public function statuses(): array
    {
        return [
            'draft' => __('Draft'),
            'review' => __('In review'),
            'published' => __('Published'),
            'archived' => __('Archived'),
            'live' => __('Live'),
            'scheduled' => __('Scheduled'),
            'expired' => __('Expired'),
            'expiring' => __('Upcoming expiration'),
            'due' => __('Review due'),
        ];
    }

    public function workflow(array $post): string
    {
        if ($post['status'] !== 'published') {
            return (string) $post['status'];
        }
        $now = gmdate('Y-m-d H:i:s');
        if (!empty($post['expire_at']) && $post['expire_at'] <= $now) {
            return 'expired';
        }
        return !empty($post['publish_at']) && $post['publish_at'] > $now ? 'scheduled' : 'live';
    }

    public function filters(): array
    {
        $status = $this->param('status');
        $sort = $this->param('sort');
        $store = $this->param('store_id');
        return [
            'q' => mb_substr(trim($this->param('q')), 0, 250),
            'status' => isset($this->statuses()[$status]) ? $status : '',
            'term_id' => max(0, (int) $this->param('term_id')),
            'store_id' => ctype_digit($store) ? (int) $store : '',
            'featured' => $this->param('featured') === '1' ? 1 : '',
            'sort' => in_array($sort, ['updated', 'popular', 'schedule', 'expiry', 'review', 'id'], true) ? $sort : 'updated',
        ];
    }

    public function posts(): array
    {
        return $this->studio->posts($this->filterQuery($this->filters()), $this->pageNumber(), self::PAGE_SIZE);
    }

    public function filterQuery(array $filters): array
    {
        return array_filter($filters, static fn ($value, $key): bool => $value !== '' && ($key !== 'term_id' || $value), ARRAY_FILTER_USE_BOTH);
    }

    public function insights(string $view): array
    {
        return $this->insights->report(
            $this->pageNumber(), $view, $this->getAuthorization()->isAllowed('Magento_Catalog::products')
        );
    }

    public function mailActivity(): array
    {
        return $this->can('config') ? $this->insights->mail() : [];
    }

    public function revenue(int $days): array
    {
        return $this->can('revenue') ? $this->attribution->report($days) : [];
    }

    public function counts(): array
    {
        $counts = [];
        $filters = $this->filterQuery($this->filters());
        unset($filters['sort']);
        foreach (['', 'draft', 'review', 'live', 'scheduled', 'due'] as $status) {
            $counts[$status] = $this->studio->count(array_replace($filters, ['status' => $status]));
        }
        return $counts;
    }

    public function calendar(string $status): array
    {
        $sort = match ($status) {
            'scheduled' => 'schedule',
            'expiring' => 'expiry',
            'due' => 'review',
            default => 'updated',
        };
        return $this->studio->posts(['status' => $status, 'sort' => $sort], 1, 25);
    }

    public function calendarMonth(): \DateTimeImmutable
    {
        $now = new \DateTimeImmutable('first day of this month 00:00:00', new \DateTimeZone('UTC'));
        $month = $this->param('month');
        if (!preg_match('/\A20[0-9]{2}-(0[1-9]|1[0-2])\z/', $month)) {
            return $now;
        }
        return \DateTimeImmutable::createFromFormat('!Y-m', $month, new \DateTimeZone('UTC')) ?: $now;
    }

    public function calendarArticles(\DateTimeImmutable $month): array
    {
        return $this->studio->posts([
            'status' => 'published',
            'from' => $month->format('Y-m-d'),
            'until' => $month->modify('+1 month')->format('Y-m-d'),
            'sort' => 'schedule',
        ], 1, 100);
    }

    public function post(): array
    {
        $id = (int) $this->param('id');
        return ($id > 0 ? $this->studio->post($id) : null) ?? [
            'id' => 0, 'version' => 0, 'status' => 'draft', 'store_ids' => [0], 'allow_comments' => 1,
        ];
    }

    public function postForm(array $post): array
    {
        return $this->recover('post', $post);
    }

    public function termForm(): array
    {
        $id = (int) $this->param('id');
        $kind = $this->kind();
        $term = ($id > 0 ? $this->studio->term($id) : null) ?? [
            'id' => 0, 'kind' => $kind, 'store_ids' => [0], 'enabled' => 1, 'position' => 0,
        ];
        return $this->recover('term', $term);
    }

    private function recover(string $type, array $record): array
    {
        $key = 'kramkit_blog_' . $type . '_' . $record['id'];
        $stored = $this->persistor->get($key);
        $this->persistor->clear($key);
        if (!is_array($stored) || (int) ($stored['version'] ?? 0) !== (int) ($record['version'] ?? 0)) {
            return $record;
        }
        return array_replace($record, $stored);
    }

    public function revisionList(int $id): array
    {
        return $id ? $this->studio->revisions($id) : [];
    }

    public function preview(): array
    {
        $post = $this->post();
        $version = (int) $this->param('revision');
        return $version > 0 ? ($this->studio->revision((int)$post['id'], $version) ?? $post) : $post;
    }

    public function comparison(array $past, array $current): array
    {
        $fields = [
            'title' => __('Title'), 'slug' => __('URL key'), 'excerpt' => __('Excerpt'),
            'body' => __('Article body'), 'status' => __('Status'), 'publish_at' => __('Publish at (UTC)'),
            'expire_at' => __('Expire at (UTC)'), 'review_at' => __('Review due (UTC)'),
            'image' => __('Cover image'), 'image_alt' => __('Alternative text'),
            'featured' => __('Featured'), 'allow_comments' => __('Allow comments'),
            'meta_title' => __('Meta title'), 'meta_description' => __('Meta description'),
            'translation_key' => __('Translation key'), 'canonical' => __('Canonical URL'), 'noindex' => __('Exclude from indexing'),
            'store_ids' => __('Store views'), 'group_ids' => __('Customer groups'),
            'categories' => __('Categories'), 'authors' => __('Authors'), 'tags' => __('Tags'),
            'series' => __('Series'), 'part' => __('Series part'), 'related_ids' => __('Related article IDs'),
            'skus' => __('Product SKUs'), 'notes' => __('Editorial notes')
        ];
        $labels = [
            'store_ids' => $this->storeOptions(), 'group_ids' => $this->groupOptions()
        ];
        foreach (Fields::TERM_FIELDS as $field => $kind) {
            $labels[$field] = array_column($this->terms($kind), 'name', 'id');
        }
        $changes = [];
        foreach ($fields as $field => $label) {
            if (($past[$field] ?? null) === ($current[$field] ?? null)) {
                continue;
            }
            $values = [];
            foreach ([$past, $current] as $entry) {
                $v = $entry[$field] ?? '';
                if (isset($labels[$field])) {
                    $v = array_map(static fn ($id) => $labels[$field][$id] ?? '#' . $id, (array)$v);
                    if ($field === 'group_ids' && !$v) {
                        $v = (string)__('Everyone');
                    }
                }
                if (in_array($field, ['featured','allow_comments','noindex'], true)) {
                    $v = $v ? __('Yes') : __('No');
                }
                $values[] = is_array($v) ? implode(', ', $v) : (string)$v;
            }
            $changes[] = ['label' => $label, 'values' => $values];
        }
        return $changes;
    }

    public function clean(string $html): string
    {
        return $this->content->clean($html);
    }

    public function links(): Links
    {
        return $this->links;
    }

    public function kinds(): array
    {
        return ['category' => __('Categories'), 'tag' => __('Tags'), 'author' => __('Authors'), 'series' => __('Series')];
    }

    public function kind(): string
    {
        $kind = $this->param('kind', 'category');
        return isset($this->kinds()[$kind]) ? $kind : 'category';
    }

    public function terms(?string $kind = null): array
    {
        return $this->termCache[$kind ?? 'all'] ??= $this->studio->terms($kind);
    }

    public function storeOptions(): array
    {
        $options = [0 => __('All Store Views')];
        foreach ($this->stores->getStores() as $store) {
            $options[(int) $store->getId()] = $store->getName() . ' (' . $store->getCode() . ')';
        }
        return $options;
    }

    public function groupOptions(): array
    {
        $options = [];
        foreach ($this->groups->create() as $group) {
            $options[(int) $group->getId()] = $group->getCustomerGroupCode();
        }
        return $options;
    }

    public function ids(array|string|null $value): array
    {
        return array_map('intval', is_array($value) ? $value : preg_split('/\s*,\s*/', $value ?? '', -1, PREG_SPLIT_NO_EMPTY));
    }

    public function commaList(array|string|null $value): string
    {
        return is_array($value) ? implode(', ', $value) : (string) $value;
    }

    public function localDate(?string $date): string
    {
        return $date ? str_replace(' ', 'T', substr($date, 0, 19)) : '';
    }

    public function displayDate(?string $date): string
    {
        return $date ? substr(str_replace('T', ' ', $date), 0, 16) : '';
    }

    public function pageCount(int $total): int
    {
        return max(1, (int) ceil($total / self::PAGE_SIZE));
    }

    public function commentStatus(): string
    {
        $status = $this->param('filter', 'pending');
        return in_array($status, ['', ...Fields::COMMENT_STATUS], true) ? $status : 'pending';
    }

    public function comments(): array
    {
        return $this->studio->comments($this->commentStatus(), $this->pageNumber(), self::PAGE_SIZE);
    }

    public function draftScope(array $post): string
    {
        return (int) $this->authSession->getUser()?->getId() . ':' . (int) ($post['id'] ?? 0);
    }

    public function heading(): Phrase
    {
        return match ($this->section()) {
            'calendar' => __('Editorial calendar'),
            'term' => __('Taxonomy'),
            'comment' => __('Comments'),
            default => __('Articles'),
        };
    }
}
