<?php
declare(strict_types=1);

namespace KramKit\Blog\Model\Subscription;

use KramKit\Blog\Model\{Database, Settings};
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Encryption\EncryptorInterface;

class Consent
{
    private const VERSION = 1;
    private const TOKEN_SECONDS = 86400;
    private const RESEND_SECONDS = 1200;
    private const HOURLY_LIMIT = 12;

    public function __construct(
        private readonly Database $sql,
        private readonly Settings $settings,
        private readonly DeploymentConfig $deployment,
        private readonly EncryptorInterface $encryptor,
        private readonly Mailer $mailer
    ) {
    }

    public function enabled(int $store): bool
    {
        return $store > 0 && $this->settings->enabled($store)
            && (bool)$this->settings->value('subscriptions/enabled', $store);
    }

    public function request(int $store, string $address, string $source): void
    {
        $email = strtolower(trim($address));
        if (!$this->enabled($store) || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $time = time();
        $token = $this->sql->transaction(function () use ($store, $email, $source, $time): ?string {
            if (!$this->reserveRequest($store, $source, $time)) {
                return null;
            }

            $db = $this->sql->db();
            $table = $this->sql->table('subscriber');
            $now = $this->date($time);
            $db->insertOnDuplicate($table, [
                'store_id' => $store, 'email' => $email, 'requested_at' => $now,
                'consent_version' => self::VERSION,
            ], ['store_id']);
            $row = $db->fetchRow($this->sql->select('subscriber')
                ->where('store_id = ?', $store)->where('email = ?', $email)->forUpdate());
            if ($row['confirmed_at'] !== null || (
                $row['confirm_hash'] !== null && $row['requested_at'] > $this->date($time - self::RESEND_SECONDS)
            )) {
                return null;
            }

            $token = bin2hex(random_bytes(32));
            $db->update($table, [
                'confirm_hash' => hash('sha256', $token),
                'confirm_expires' => $this->date($time + self::TOKEN_SECONDS),
                'requested_at' => $now,
                'consent_version' => self::VERSION,
            ], ['id = ?' => (int)$row['id']]);
            return $token;
        });
        if ($token !== null && $this->enabled($store)) {
            $this->mailer->confirmation($store, $email, $token)->sendMessage();
        }
    }

    public function confirm(int $store, string $token): bool
    {
        if (!$this->validToken($token) || !$this->enabled($store)) {
            return false;
        }
        $leave = bin2hex(random_bytes(32));
        $now = $this->date(time());
        return $this->sql->db()->update($this->sql->table('subscriber'), [
            'confirmed_at' => $now,
            'confirm_hash' => null,
            'confirm_expires' => null,
            'leave_hash' => hash('sha256', $leave),
            'leave_secret' => $this->encryptor->encrypt($leave),
        ], [
            'store_id = ?' => $store,
            'confirm_hash = ?' => hash('sha256', $token),
            'confirm_expires > ?' => $now,
            'confirmed_at IS NULL',
        ]) === 1;
    }

    public function unsubscribe(int $store, string $token): bool
    {
        return $store > 0 && $this->validToken($token) && $this->sql->db()->delete(
            $this->sql->table('subscriber'),
            ['store_id = ?' => $store, 'leave_hash = ?' => hash('sha256', $token)]
        ) === 1;
    }

    public function leaveToken(array $subscriber): string
    {
        $token = (string)$this->encryptor->decrypt($subscriber['leave_secret']);
        if (!$this->validToken($token) || !hash_equals($subscriber['leave_hash'], hash('sha256', $token))) {
            throw new \RuntimeException('The unsubscribe token is unavailable.');
        }
        return $token;
    }

    public function validToken(string $token): bool
    {
        return preg_match('/^[0-9a-f]{64}$/D', $token) === 1;
    }

    public function prune(): void
    {
        $db = $this->sql->db();
        $subscribers = $db->quoteIdentifier($this->sql->table('subscriber'));
        $rate = $db->quoteIdentifier($this->sql->table('subscription_rate'));
        $db->query("DELETE FROM $subscribers WHERE confirm_expires <= ? AND confirmed_at IS NULL ORDER BY confirm_expires, id LIMIT 500", [
            $this->date(time())
        ]);
        $db->query("DELETE FROM $rate WHERE bucket < ? ORDER BY bucket, store_id, source_hash LIMIT 500", [$this->date(time() - self::TOKEN_SECONDS)]);
    }

    private function reserveRequest(int $store, string $source, int $time): bool
    {
        $address = inet_pton($source);
        $sourceHash = hash_hmac('sha256', $address === false ? 'unknown' : $address,
            (string)$this->deployment->get('crypt/key'));
        $bucket = gmdate('Y-m-d H:00:00', $time);
        $db = $this->sql->db();
        $db->insertOnDuplicate($this->sql->table('subscription_rate'), [
            'store_id' => $store, 'source_hash' => $sourceHash, 'bucket' => $bucket, 'attempts' => 1,
        ], ['attempts' => new \Zend_Db_Expr('LEAST(attempts + 1, ' . (self::HOURLY_LIMIT + 1) . ')')]);
        return (int)$db->fetchOne($this->sql->select('subscription_rate', 'attempts')
            ->where('store_id = ?', $store)->where('source_hash = ?', $sourceHash)->where('bucket = ?', $bucket))
            <= self::HOURLY_LIMIT;
    }

    private function date(int $timestamp): string
    {
        return gmdate('Y-m-d H:i:s', $timestamp);
    }
}
