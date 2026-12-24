<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\{ScopeInterface, StoreManagerInterface};

class Discovery
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Content $content,
        private readonly Links $links,
        private readonly StoreManagerInterface $stores,
        private readonly ScopeConfigInterface $config,
        private readonly Library $library,
        private readonly Database $sql
    ) {
    }

    public function metadata(array $data): array
    {
        $item = $data['post'] ?? $data['term'];
        $terms = array_column($data['terms'], 'name', 'id');
        $tokens = [
            '{title}' => $data['title'], '{blog}' => $data['home'], '{summary}' => $data['intro'],
            '{store}' => $this->stores->getStore()->getName(),
            '{author}' => $terms[$item['authors'][0] ?? 0] ?? '',
            '{category}' => $terms[$item['categories'][0] ?? 0] ?? ''
        ];
        $title = $item ? $item['meta_title'] : ($data['archive'] ? '' : $this->settings->value('general/meta_title'));
        $description = $item ? $item['meta_description'] : $this->settings->value('general/meta_description');
        if (!$title && $item) {
            $title = trim(strtr($this->settings->value('seo/title'), $tokens));
        }
        $title = $title ?: $data['title'];
        if ($data['page'] > 1) {
            $title .= ' · ' . __('Page %1', $data['page']);
        }
        if (!$description) {
            $text = trim(strtr($this->settings->value('seo/description') ?: '{summary}', $tokens));
            $description = mb_strlen($text) > 160 ? rtrim(mb_substr($text, 0, 159)) . '…' : $text;
        }
        $image = $item['image'] ?? '';
        if ($image === '') {
            try {
                $image = $this->content->url($this->settings->value('seo/image'), true);
            } catch (LocalizedException) {
                $image = '';
            }
        }
        $image = $this->links->image($image);
        $noindex = !empty($item['noindex']) || !empty($item['group_ids']) || $data['q'] !== '' || $data['sort'] !== 'latest';
        $alternates = !$noindex && $data['post'] ? $this->alternates($data['post']) : [];
        return compact('title', 'description', 'image', 'alternates', 'noindex');
    }

    /** Do not guess a locale when multiple live translations would claim it. */
    public function alternates(array $post): array
    {
        $key = $post['translation_key'] ?? '';
        if (!$key || $post['group_ids'] || $post['canonical'] || $post['noindex'] || !$this->settings->value('seo/alternates')) {
            return [];
        }
        $locales = [];
        foreach ($this->stores->getStores() as $store) {
            $id = (int)$store->getId();
            if (!$store->isActive() || !$this->settings->enabled($id) || !$this->settings->value('seo/alternates', $id)) {
                continue;
            }
            $locale = str_replace('_', '-', (string)$this->config->getValue('general/locale/code', ScopeInterface::SCOPE_STORE, $id));
            if (!preg_match('/^[a-z]{2,3}(-[A-Z]{2})?$/D', $locale)) {
                continue;
            }
            $locales[$id] = $locale;
        }
        $ownId = (int)$this->stores->getStore()->getId();
        if (!isset($locales[$ownId]) || count(array_unique($locales)) < 2) {
            return [];
        }

        // Load one translation family. Only public, live editions qualify for language links.
        $query = $this->library->filtered(['status' => 'live'])->reset(Select::COLUMNS)
            ->columns(['id', 'slug', 'store_ids'])->where('translation_key = ?', $key)
            ->where("post.group_ids = ''")->where('noindex = 0')->where("canonical = ''");
        $options = [];
        $own = '';
        foreach ($this->sql->db()->fetchAll($query) as $row) {
            $ids = $row['store_ids'] === '0' ? array_keys($locales) : explode(',', $row['store_ids']);
            foreach ($ids as $id) {
                if (!isset($locales[$id])) {
                    continue;
                }
                $locale = $locales[$id];
                $options[$locale][] = $this->links->post($row, (int)$id);
                if ((int)$id === $ownId && (int)$row['id'] === $post['id']) {
                    $own = $locale;
                }
            }
        }
        $result = [];
        foreach ($options as $language => $urls) {
            if (count($urls) === 1) {
                $result[$language] = $urls[0];
            }
        }
        return count($result) > 1 && isset($result[$own]) ? $result : [];
    }
}
