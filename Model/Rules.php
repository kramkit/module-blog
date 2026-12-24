<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;

class Rules
{
    public function __construct(
        private readonly Content $content,
        private readonly StoreManagerInterface $stores,
        private readonly ResourceConnection $resource
    ) {
    }

    public function post(array $data): array
    {
        $row = $this->common($data, 'title');
        $row['status'] = $data['status'] ?? 'draft';
        if (!in_array($row['status'], ['draft','review','published','archived'], true)) {
            throw new LocalizedException(__('Choose a valid post status.'));
        }
        $row['body'] = $this->content->clean((string)($data['body'] ?? ''));
        $row += $this->content->readingInfo($row['body']);
        $row['translation_key'] = $this->text($data, 'translation_key', 80);
        if ($row['translation_key'] !== '' && !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $row['translation_key'])) {
            throw new LocalizedException(__('Use lowercase letters, digits and single hyphens for the translation key.'));
        }
        foreach (['publish_at','expire_at','review_at'] as $key) {
            $row[$key] = $this->date(trim((string)($data[$key] ?? '')));
        }
        if ($row['status'] === 'published') {
            if ($this->content->plain($row['body']) === '' && !str_contains($row['body'], '<img ')) {
                throw new LocalizedException(__('Add content before publishing this article.'));
            }
            $row['publish_at'] ??= gmdate('Y-m-d H:i:s');
        }
        if ($row['expire_at'] && $row['publish_at'] && $row['expire_at'] <= $row['publish_at']) {
            throw new LocalizedException(__('The end date must follow the publication date.'));
        }
        foreach (['featured','allow_comments','noindex'] as $key) {
            $row[$key] = (int)(bool)($data[$key] ?? ($key === 'allow_comments'));
        }
        $row['part'] = $this->number($data['part'] ?? 0);
        $row['canonical'] = $this->content->url($this->text($data, 'canonical', 1024));
        $row['image_alt'] = $this->text($data, 'image_alt', 255);
        $row['excerpt'] = $this->text($data, 'excerpt', 5000);
        $row['notes'] = $this->text($data, 'notes', 15000);
        $groups = $this->ids($data['group_ids'] ?? [], true);
        if ($groups) {
            $db = $this->resource->getConnection();
            $existing = $db->fetchCol($db->select()->from($this->resource->getTableName('customer_group'), 'customer_group_id'));
            if (array_diff($groups, $existing)) {
                throw new LocalizedException(__('Select existing customer groups.'));
            }
        }
        $row['group_ids'] = implode(',', $groups);
        $row['related_ids'] = implode(',', $this->ids($data['related_ids'] ?? []));
        return $row;
    }

    public function term(array $data): array
    {
        $row = $this->common($data, 'name');
        $row['kind'] = $data['kind'] ?? '';
        if (!isset(Library::TERMS[$row['kind']])) {
            throw new LocalizedException(__('Choose a category, author, tag or series.'));
        }
        $row['parent_id'] = $row['kind'] === 'category' ? $this->number($data['parent_id'] ?? 0) : 0;
        $row['enabled'] = (int)(bool)($data['enabled'] ?? true);
        $row['position'] = $this->number($data['position'] ?? 0);
        $row['link'] = $this->content->url($this->text($data, 'link', 1024));
        $row['description'] = $this->text($data, 'description', 15000);
        return $row;
    }

    public function ids(array|string $values, bool $zero = false): array
    {
        $ids = [];
        foreach ($this->values($values) as $value) {
            $id = $this->number($value);
            if (!$id && !$zero) {
                throw new LocalizedException(__('Use positive record IDs.'));
            }
            $ids[$id] = $id;
        }
        return array_values($ids);
    }

    public function values(array|string $values): array
    {
        $items = is_string($values) ? explode(',', $values) : $values;
        if (count($items) > 1000) {
            throw new LocalizedException(__('Select up to 1,000 values at a time.'));
        }
        $result = [];
        foreach ($items as $item) {
            if (!is_scalar($item)) {
                throw new LocalizedException(__('Invalid list value.'));
            }
            if (trim((string)$item) !== '') {
                $result[] = trim((string)$item);
            }
        }
        return array_unique($result);
    }

    private function common(array $data, string $key): array
    {
        $row = [$key => $this->text($data, $key, 255)];
        if ($row[$key] === '') {
            throw new LocalizedException(__('A title or name is required.'));
        }
        $slug = $this->text($data, 'slug', 180);
        $row['slug'] = $slug !== '' ? $slug : $this->content->slug($row[$key]);
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $row['slug'])
            || ($key === 'title' && in_array($row['slug'], ['feed','archive','author','tag','category','series'], true))
        ) {
            throw new LocalizedException(__('Use a unique URL key with lowercase letters, digits and single hyphens.'));
        }
        $row['meta_title'] = $this->text($data, 'meta_title', 255);
        $row['meta_description'] = $this->text($data, 'meta_description', 1024);
        $row['image'] = $this->content->url($this->text($data, 'image', 1024), true);
        $stores = $this->ids($data['store_ids'] ?? [0], true);
        if (!$stores || array_diff($stores, array_keys($this->stores->getStores(true)))) {
            throw new LocalizedException(__('Select valid store views.'));
        }
        $row['store_ids'] = in_array(0, $stores, true) ? '0' : implode(',', $stores);
        return $row;
    }

    private function text(array $data, string $key, int $limit): string
    {
        $text = trim((string)($data[$key] ?? ''));
        if (!mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > $limit) {
            throw new LocalizedException(__('Use up to %1 UTF-8 characters for %2.', $limit, $key));
        }
        return $text;
    }

    private function number(mixed $value): int
    {
        if ($value === '') {
            return 0;
        }
        if (!ctype_digit((string)$value) || (int)$value > 4294967295) {
            throw new LocalizedException(__('Enter a valid non-negative whole number.'));
        }
        return (int)$value;
    }

    private function date(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $value = str_replace('T', ' ', $value);
        $value .= match (strlen($value)) { 10 => ' 00:00:00', 16 => ':00', default => '' };
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d H:i:s') !== $value || (int)$date->format('Y') < 1000) {
            throw new LocalizedException(__('Enter a valid UTC date and time.'));
        }
        return $value;
    }
}
