<?php
declare(strict_types=1);

namespace KramKit\Blog\Model;

use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Cache\Type\Block;
use Psr\Log\LoggerInterface;

/** Store only audience-scoped reading data. Product pricing, discussion and session controls are resolved separately. */
class ReadingCache
{
    private const LIFETIME = 120;

    public function __construct(
        private readonly Database $sql,
        private readonly StateInterface $state,
        private readonly Block $cache,
        private readonly LoggerInterface $logger
    ) {
    }

    public function remember(array $scope, callable $build, ?string $liveLikes = null): ?array
    {
        $db = $this->sql->db();
        if (!$this->state->isEnabled(Block::TYPE_IDENTIFIER) || $db->getTransactionLevel() > 0) {
            return $build();
        }
        $query = $this->sql->select('generation', 'stamp')->where('generation.id = 1');
        if ($liveLikes !== null) {
            // The slug is unique. Only use the live count after an audience-scoped cache hit for that exact ID.
            $query->joinLeft(['current_post' => $this->sql->table('post')],
                $db->quoteInto('current_post.slug = ?', $liveLikes), ['id', 'likes']);
        }
        $generation = $db->fetchRow($query);
        if (!$generation) {
            return $build();
        }
        $stamp = $generation['stamp'];
        $key = 'KKB_READ_2_' . hash('sha256', json_encode([$stamp, $scope], JSON_THROW_ON_ERROR));
        try {
            $raw = $this->cache->load($key);
            if ($raw !== false) {
                $saved = json_decode((string)$raw, true, 512, JSON_THROW_ON_ERROR);
                if (($saved['until'] ?? 0) > time() && is_array($saved['data'] ?? null)) {
                    $data = $saved['data'];
                    if ($liveLikes !== null) {
                        if (empty($generation['id']) || (int)$generation['id'] !== ($data['post']['id'] ?? null)) {
                            return $build();
                        }
                        $data['post']['likes'] = (int)$generation['likes'];
                    }
                    return $data;
                }
            }
        } catch (\Exception $e) {
            $this->logger->warning('Blog reading cache unavailable.', ['exception' => $e]);
            return $build();
        }
        $start = time();
        $value = $build();
        if (!$value || isset($value['redirect'])) {
            return $value;
        }
        $until = $start + self::LIFETIME;
        // A scheduled publication or expiry must not need a cache flush or a running cron job.
        $from = gmdate('Y-m-d H:i:s', $start);
        foreach (['publish_at','expire_at'] as $date) {
            $next = $db->fetchOne($this->sql->select('post', $date)->where('status = ?', 'published')
                ->where("post.$date > ?", $from)->where("post.$date <= ?", gmdate('Y-m-d H:i:s', $until))
                ->order("post.$date ASC")->limit(1));
            if ($next) {
                $until = (int)strtotime($next . ' UTC');
            }
        }
        try {
            $raw = json_encode(['until' => $until, 'data' => $value], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if (strlen($raw) < 500000 && $until > time()) {
                $this->cache->save($raw, $key, ['KRAMKIT_BLOG'], self::LIFETIME);
            }
        } catch (\Exception $e) {
            $this->logger->warning('Blog reading cache could not be populated.', ['exception' => $e]);
        }
        return $value;
    }
}
