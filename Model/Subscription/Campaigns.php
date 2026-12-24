<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Subscription;

use KramKit\Blog\Model\{Database, Library, Settings};
use Magento\Framework\DB\Select;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;

class Campaigns
{
    private const DISCOVERY_LIMIT = 25;
    private const MAX_AGE = 86400;
    private const MAX_PREPARATIONS = 3;

    public function __construct(
        private readonly Database $sql,
        private readonly Library $library,
        private readonly Consent $consent,
        private readonly Mailer $mailer,
        private readonly LockManagerInterface $locks,
        private readonly LoggerInterface $logger,
        private readonly Settings $settings
    ) {
    }

    public function run(int $store, bool $active = true): void
    {
        $lock = 'kramkit_blog_campaign_' . $store;
        if ($store < 1 || !$this->locks->lock($lock, 0)) {
            return;
        }
        try {
            $this->runLocked($store, $active);
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function runLocked(int $store, bool $active): void
    {
        $db = $this->sql->db();
        $now = $this->now();
        $state = $this->sql->table('subscription_state');
        $campaign = $this->sql->table('campaign');
        $since = $db->fetchOne($this->sql->select('subscription_state', 'since_at')->where('store_id = ?', $store));
        if (!$active || !$this->consent->enabled($store)) {
            if ($since) {
                $db->update($state, ['since_at' => null], ['store_id = ?' => $store]);
            }
            $db->update($campaign, ['closed_at' => $now], ['store_id = ?' => $store, 'closed_at IS NULL']);
            return;
        }

        if (!$since) {
            $db->insertOnDuplicate($state, ['store_id' => $store, 'since_at' => $now], ['since_at']);
            return;
        }

        $oldest = gmdate('Y-m-d H:i:s', time() - self::MAX_AGE);
        $db->update($campaign, ['closed_at' => $now], [
            'store_id = ?' => $store, 'closed_at IS NULL', 'publish_at <= ?' => $oldest,
        ]);
        $this->discover($store, max($oldest, (string)$since), $now);
        $work = $this->sql->select('campaign')->where('store_id = ?', $store)
            ->where('closed_at IS NULL')->where('(retry_at IS NULL OR retry_at <= ?)', $now)
            ->order(['publish_at ASC', 'id ASC'])->limit(self::DISCOVERY_LIMIT);
        $size = (int)$this->settings->value('subscriptions/batch_size', $store);
        $size = ($size >= 1 && $size <= 250) ? $size : 10;
        $remaining = 4 * $size;
        foreach ($db->fetchAll($work) as $job) {
            if ($remaining <= 0 || !$this->consent->enabled($store)) {
                break;
            }
            $remaining -= $this->send($store, $job, min($remaining, $size));
        }
    }

    private function discover(int $store, string $since, string $now): void
    {
        $db = $this->sql->db();
        $campaign = $this->sql->table('campaign');
        $published = $this->eligible($store)->reset(Select::COLUMNS)->columns(['id', 'publish_at'])
            ->joinLeft(
                ['existing' => $campaign],
                $db->quoteInto('existing.post_id = post.id AND existing.store_id = ?', $store),
                []
            )
            ->where('existing.id IS NULL')->where('post.publish_at > ?', $since)
            ->order(['post.publish_at ASC', 'post.id ASC'])->limit(self::DISCOVERY_LIMIT);
        foreach ($db->fetchAll($published) as $post) {
            $db->insertOnDuplicate($campaign, [
                'store_id' => $store, 'post_id' => (int)$post['id'], 'publish_at' => $post['publish_at'],
                'opened_at' => $now,
            ], ['store_id']);
        }
    }

    private function send(int $store, array $job, int $limit): int
    {
        $db = $this->sql->db();
        $campaign = $this->sql->table('campaign');
        $id = (int)$job['id'];
        $match = ['id = ?' => $id];
        $people = $this->sql->select('subscriber')->where('store_id = ?', $store)
            ->where('id > ?', (int)$job['cursor_id'])
            ->where('confirmed_at < ?', $job['publish_at'])
            ->order('id ASC')->limit($limit);
        $attempts = 0;
        foreach ($db->fetchAll($people) as $person) {
            if (!$this->consent->enabled($store)) {
                return $attempts;
            }
            ++$attempts;
            $post = $this->currentPost($store, $job);
            if (!$post) {
                $db->update($campaign, ['closed_at' => $this->now()], $match);
                return $attempts;
            }
            $personId = (int)$person['id'];
            try {
                $transport = $this->mailer->article($store, $person['email'], $post, $this->consent->leaveToken($person));
            } catch (\Exception) {
                $tries = (int)$job['retries'] + 1;
                if ($tries < self::MAX_PREPARATIONS) {
                    $db->update($campaign, [
                        'retries' => $tries,
                        'retry_at' => gmdate('Y-m-d H:i:s', time() + $tries * 300),
                    ], $match);
                    return $attempts;
                }
                $this->advance($id, $personId, true);
                $job['retries'] = 0;
                $this->logger->warning('Blog article email could not be prepared.', ['campaign' => $id]);
                continue;
            }

            if (!$this->consent->enabled($store) || !$this->currentPost($store, $job)) {
                $db->update($campaign, ['closed_at' => $this->now()], $match);
                return $attempts;
            }

            // Claim before handing off to mail. After handoff, an exception can mean acceptance is unknown.
            if (!$this->claim($store, $job, $personId)) {
                continue;
            }
            $job['retries'] = 0;
            try {
                $transport->sendMessage();
                $db->update($campaign, [
                    'failed' => new \Zend_Db_Expr('failed - 1'),
                    'accepted' => new \Zend_Db_Expr('accepted + 1'),
                ], $match);
            } catch (\Exception) {
                $this->logger->warning('Blog article email delivery was unconfirmed.', ['campaign' => $id]);
            }
        }

        if ($attempts < $limit) {
            $db->update($campaign, ['closed_at' => $this->now()], $match);
        }
        return $attempts;
    }

    private function currentPost(int $store, array $job): array|false
    {
        return $this->sql->db()->fetchRow($this->eligible($store)->reset(Select::COLUMNS)
            ->columns(['title', 'slug', 'excerpt', 'summary'])
            ->where('post.id = ?', (int)$job['post_id'])->where('post.publish_at = ?', $job['publish_at']));
    }

    private function claim(int $store, array $job, int $person): bool
    {
        return $this->sql->transaction(function () use ($store, $job, $person): bool {
            $active = $this->sql->db()->fetchOne($this->sql->select('subscriber', 'id')
                ->where('store_id = ?', $store)->where('id = ?', $person)
                ->where('confirmed_at < ?', $job['publish_at'])->forUpdate());
            $this->advance((int)$job['id'], $person, (bool)$active);
            return (bool)$active;
        });
    }

    private function advance(int $campaign, int $person, bool $reserveFailure): void
    {
        $progress = ['cursor_id' => $person, 'retries' => 0, 'retry_at' => null];
        if ($reserveFailure) {
            $progress['failed'] = new \Zend_Db_Expr('failed + 1');
        }
        $this->sql->db()->update($this->sql->table('campaign'), $progress, ['id = ?' => $campaign]);
    }

    private function eligible(int $store): Select
    {
        return $this->library->visible($store, null)->where('post.noindex = 0')->where("post.canonical = ''");
    }

    private function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
