<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class Editions
{
    public function __construct(
        private readonly Database $sql,
        private readonly Studio $studio,
        private readonly EditionCoverage $coverage,
        private readonly StoreManagerInterface $stores,
        private readonly ScopeConfigInterface $config,
        private readonly Settings $settings
    ) {
    }

    public function panel(array $article): array
    {
        $stores = $this->storeViews();
        $members = $this->coverage->members($article['translation_key']);
        if (!$members) {
            $members = [$article];
        }
        $switch = $this->switchSource($article, $members, $stores);
        foreach ($stores as $id => &$store) {
            $store['articles'] = array_values(array_filter(
                $members,
                fn(array $member): bool => $this->coverage->covers($member['store_ids'], $id)
            ));
            $store['can_create'] = !$this->hasDedicatedEdition($id, $store['articles']);
        }
        return ['stores' => $stores, 'switch' => $switch];
    }

    public function create(int $id, int $version, int $target, bool $publisher, string $actor): int
    {
        return $this->studio->transaction(function () use ($id, $version, $target, $publisher, $actor): int {
            $source = $this->lockedArticle($id, $version);
            $stores = $this->storeViews();
            if (!isset($stores[$target])) {
                throw new LocalizedException(__('Select an existing storefront store view.'));
            }
            $key = $source['translation_key'];
            $members = $key === '' ? [$source] : $this->coverage->members($key, true);
            if ($this->hasDedicatedEdition($target, $members)) {
                throw new LocalizedException(__('A dedicated edition already exists for that store view. Open it from the editions panel.'));
            }
            $slug = $this->editionSlug($source['slug'], $stores[$target]['code']);
            if ($key === '') {
                if ($source['status'] === 'published' && !$publisher) {
                    throw new LocalizedException(__('A publisher must start the edition family for this published article.'));
                }
                do {
                    $key = 'edition-' . $id . '-' . bin2hex(random_bytes(6));
                } while ($this->coverage->members($key, true));
                $source['translation_key'] = $key;
                $this->studio->save($source, $actor);
            }
            return $this->studio->save(array_replace($source, [
                'id' => 0,
                'version' => 0,
                'slug' => $slug,
                'status' => 'draft',
                'store_ids' => [$target],
                'featured' => 0,
                'publish_at' => null,
                'expire_at' => null,
                'review_at' => null,
                'canonical' => ''
            ]), $actor);
        });
    }

    public function publishAndSwitch(int $id, int $version, int $sourceId, int $sourceVersion, string $actor): void
    {
        $this->studio->transaction(function () use ($id, $version, $sourceId, $sourceVersion, $actor): void {
            $edition = $this->lockedArticle($id, $version);
            $stores = $this->storeViews();
            $members = $this->coverage->members($edition['translation_key'], true);
            $switch = $this->switchSource($edition, $members, $stores);
            if (!$switch || $switch['source']['id'] !== $sourceId || $switch['source']['version'] !== $sourceVersion) {
                throw new LocalizedException(__('Store view coverage or one of the articles changed. Reload and review the current editions.'));
            }
            $source = $this->lockedArticle($sourceId, $sourceVersion);
            $source['store_ids'] = $switch['keep'];
            $edition['status'] = 'published';
            $this->studio->save($source, $actor);
            $this->studio->save($edition, $actor);
        });
    }

    private function switchSource(array $edition, array $members, array $stores): ?array
    {
        $target = (int)($edition['store_ids'][0] ?? 0);
        if (count($edition['store_ids']) !== 1 || !isset($stores[$target]) || !$stores[$target]['active']
            || !$this->settings->enabled($target) || !in_array($edition['status'], ['draft', 'review'], true)
            || $edition['group_ids'] || $edition['publish_at'] || $edition['expire_at']
        ) {
            return null;
        }
        $now = gmdate('Y-m-d H:i:s');
        $owners = array_values(array_filter($members, fn(array $member): bool =>
            $member['id'] !== $edition['id'] && $member['status'] === 'published'
            && $member['publish_at'] && $member['publish_at'] <= $now
            && (!$member['expire_at'] || $member['expire_at'] > $now)
            && $this->coverage->covers($member['store_ids'], $target)));
        if (count($owners) !== 1 || $owners[0]['group_ids'] !== '') {
            return null;
        }
        $source = $owners[0];
        $scope = in_array(0, $source['store_ids'], true)
            ? array_keys($stores) : array_intersect($source['store_ids'], array_keys($stores));
        $keep = array_values(array_diff($scope, [$target]));
        return $keep ? ['source' => $source, 'target' => $target, 'keep' => $keep] : null;
    }

    private function lockedArticle(int $id, int $version): array
    {
        $query = $this->sql->select('post', 'version')->where('id = ?', $id)->forUpdate();
        $current = $this->sql->db()->fetchOne($query);
        if (!$current || (int)$current !== $version || !($article = $this->studio->post($id))) {
            throw new LocalizedException(__('This article changed or was removed. Reload it before managing editions.'));
        }
        return $article;
    }

    private function hasDedicatedEdition(int $target, array $members): bool
    {
        foreach ($members as $member) {
            if ($member['store_ids'] === [$target]) {
                return true;
            }
        }
        return false;
    }

    private function storeViews(): array
    {
        $views = [];
        foreach ($this->stores->getStores() as $store) {
            $id = (int)$store->getId();
            $views[$id] = [
                'name' => (string)$store->getName(),
                'code' => (string)$store->getCode(),
                'active' => (bool)$store->isActive(),
                'locale' => (string)$this->config->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $id)
            ];
        }
        return $views;
    }

    private function editionSlug(string $source, string $code): string
    {
        $store = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($code)), '-');
        $base = rtrim(substr($source, 0, 105), '-') . '-' . ($store ?: 'edition');
        $base = rtrim(substr($base, 0, 167), '-');
        $slug = $base;
        while ($this->sql->db()->fetchOne($this->sql->select('post', 'id')->where('slug = ?', $slug))
            || $this->sql->db()->fetchOne($this->sql->select('alias', 'post_id')->where('slug = ?', $slug))
        ) {
            $slug = $base . '-' . bin2hex(random_bytes(6));
        }
        return $slug;
    }
}
