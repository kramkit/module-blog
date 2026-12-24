<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\Exception\LocalizedException;

class EditionCoverage
{
    public function __construct(private readonly Database $sql)
    {
    }

    /** Keep the family query on the translation key index when validating a write. */
    public function members(string $key, bool $lock = false): array
    {
        if ($key === '') {
            return [];
        }
        $select = $this->sql->select('post', [
            'id', 'version', 'title', 'store_ids', 'status', 'publish_at', 'expire_at', 'group_ids'
        ])->where('translation_key = ?', $key);
        if ($lock) {
            $select->forUpdate();
        }
        $rows = $this->sql->db()->fetchAll($select);
        foreach ($rows as &$row) {
            $row['id'] = (int)$row['id'];
            $row['version'] = (int)$row['version'];
            $row['store_ids'] = $this->ids($row['store_ids']);
        }
        return $rows;
    }

    public function covers(array $storeIds, int $storeId): bool
    {
        return in_array(0, $storeIds, true) || in_array($storeId, $storeIds, true);
    }

    public function assertAvailable(array $next, ?array $previous): void
    {
        $now = gmdate('Y-m-d H:i:s');
        if ($next['translation_key'] === '' || $next['status'] !== 'published'
            || ($next['expire_at'] !== null && $next['expire_at'] <= $now)
        ) {
            return;
        }
        $stores = $this->ids($next['store_ids']);
        if ($previous && $previous['status'] === 'published'
            && $previous['translation_key'] === $next['translation_key']
            && $this->ids($previous['store_ids']) === $stores
            && $previous['publish_at'] === $next['publish_at'] && $previous['expire_at'] === $next['expire_at']
        ) {
            return;
        }
        foreach ($this->members($next['translation_key'], true) as $member) {
            if ($member['id'] === (int)($previous['id'] ?? 0) || $member['status'] !== 'published'
                || !$member['publish_at'] || ($member['expire_at'] !== null && $member['expire_at'] <= $now)
                || ($member['expire_at'] !== null && $member['expire_at'] <= $next['publish_at'])
                || ($next['expire_at'] !== null && $next['expire_at'] <= $member['publish_at'])
            ) {
                continue;
            }
            $existing = $member['store_ids'];
            if (in_array(0, $stores, true) || in_array(0, $existing, true) || array_intersect($stores, $existing)) {
                throw new LocalizedException(__(
                    'Article #%1 in this edition family already covers a selected store view during this publication window. Review Store view editions.',
                    $member['id']
                ));
            }
        }
    }

    private function ids(string $value): array
    {
        $ids = $value === '' ? [] : array_unique(array_map('intval', explode(',', $value)));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }
}
