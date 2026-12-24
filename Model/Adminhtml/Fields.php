<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Adminhtml;

use Magento\Framework\Exception\LocalizedException;

final class Fields
{
    public const TERM_FIELDS = ['categories' => 'category', 'tags' => 'tag', 'authors' => 'author', 'series' => 'series'];
    public const POST_STATUS = ['draft', 'review', 'published', 'archived'];
    public const COMMENT_STATUS = ['pending', 'approved', 'rejected'];
    public const POST_LISTS = ['store_ids', 'group_ids', 'categories', 'tags', 'authors', 'series', 'related_ids', 'skus'];

    public function post(array $data): array
    {
        $post = $this->strings($data, [
            'id', 'version', 'title', 'slug', 'excerpt', 'body', 'image', 'image_alt', 'status', 'publish_at',
            'expire_at', 'featured', 'allow_comments', 'meta_title', 'meta_description', 'noindex', 'canonical',
            'part', 'review_at', 'notes', 'translation_key'
        ]);
        foreach (self::POST_LISTS as $field) {
            $value = $data[$field] ?? [];
            $post[$field] = is_array($value) ? $this->flat($value) : $this->scalar($value);
            if ($field === 'skus' && is_string($post[$field])) {
                $post[$field] = trim($post[$field]) === '' ? [] : str_getcsv($post[$field], ',', '"', '');
            }
        }
        if (!in_array($post['status'], self::POST_STATUS, true)) {
            throw new LocalizedException(__('Select an editorial status.'));
        }
        if ($post['store_ids'] === [] || $post['store_ids'] === '') {
            throw new LocalizedException(__('Select at least one store view or All Store Views.'));
        }
        return $post;
    }

    public function term(array $data): array
    {
        $term = $this->strings($data, [
            'id', 'kind', 'name', 'slug', 'description', 'image', 'link', 'meta_title', 'meta_description',
            'parent_id', 'position', 'enabled'
        ]);
        if (!in_array($term['kind'], self::TERM_FIELDS, true)) {
            throw new LocalizedException(__('Select a term type.'));
        }
        $term['store_ids'] = $this->flat($data['store_ids'] ?? []);
        if ($term['store_ids'] === []) {
            throw new LocalizedException(__('Select at least one store view or All Store Views.'));
        }
        return $term;
    }

    private function strings(array $data, array $keys): array
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->scalar($data[$key] ?? '');
        }
        return $result;
    }

    private function flat(mixed $value): array
    {
        if (!is_array($value)) {
            throw new LocalizedException(__('Invalid field value. Refresh the form and try again.'));
        }
        return array_map($this->scalar(...), array_values($value));
    }

    private function scalar(mixed $value): string
    {
        if (!is_scalar($value)) {
            throw new LocalizedException(__('Invalid field value. Refresh the form and try again.'));
        }
        return (string) $value;
    }
}
