<?php
declare(strict_types=1);

use KramKit\Blog\Model\{Database, Library, Settings, Studio};
use KramKit\Blog\Model\Subscription\{Campaigns, Consent, Mailer};
use Magento\Framework\App\{Bootstrap, DeploymentConfig, State};
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Mail\TransportInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\NullLogger;

if (PHP_SAPI !== 'cli' || !in_array('--local', $argv, true) || !is_file(getcwd() . '/app/bootstrap.php')) {
    exit("Run from the root of a local development store with --local.\n");
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$state = $om->get(State::class);
if ($state->getMode() !== State::MODE_DEVELOPER) {
    throw new RuntimeException('Run this test only on a development store.');
}
$state->setAreaCode('frontend');
$storeManager = $om->get(StoreManagerInterface::class);
$stores = array_map('intval', array_keys($storeManager->getStores()));
if (count($stores) < 2) {
    throw new RuntimeException('Two development store views are required to verify subscription isolation.');
}
[$store, $other] = $stores;
$storeManager->setCurrentStore($store);

$settings = new class extends Settings {
    public bool $accept = true;
    public string $batch = '';

    public function __construct()
    {
    }

    public function value(string $key, ?int $storeId = null): string
    {
        if ($key === 'subscriptions/batch_size') {
            return $this->batch;
        }
        return $this->accept && in_array($key, ['general/enabled', 'subscriptions/enabled'], true) ? '1' : '';
    }
};
$mailer = new class extends Mailer {
    public array $confirmations = [];
    public array $articles = [];
    public string $preparationFailure = '';
    public string $transportFailure = '';

    public function __construct()
    {
    }

    public function confirmation(int $store, string $email, string $token): TransportInterface
    {
        return $this->fake(function () use ($store, $email, $token): void {
            $this->confirmations[] = [$store, $email, $token];
        });
    }

    public function article(int $store, string $email, array $post, string $token): TransportInterface
    {
        if ($post['slug'] === $this->preparationFailure) {
            $this->preparationFailure = '';
            throw new RuntimeException('Simulated preparation failure');
        }
        return $this->fake(function () use ($store, $email, $post, $token): void {
            $this->articles[] = [$store, $email, $post['slug'], $token];
            if ($post['slug'] === $this->transportFailure) {
                throw new RuntimeException('Simulated uncertain transport handoff');
            }
        });
    }

    private function fake(Closure $send): TransportInterface
    {
        return new class ($send) implements TransportInterface {
            public function __construct(private readonly Closure $send)
            {
            }

            public function sendMessage(): void
            {
                ($this->send)();
            }

            public function getMessage(): never
            {
                throw new LogicException('No message object is needed for the fake transport.');
            }
        };
    }
};

$sql = $om->get(Database::class);
$db = $sql->db();
$consent = new Consent($sql, $settings, $om->get(DeploymentConfig::class), $om->get(EncryptorInterface::class), $mailer);
$campaigns = new Campaigns($sql, $om->get(Library::class), $consent, $mailer,
    $om->get(LockManagerInterface::class), new NullLogger(), $settings);
$studio = $om->get(Studio::class);
$prefix = 'subscription-check-' . bin2hex(random_bytes(5));
$email = $prefix . '@example.invalid';
$old = gmdate('Y-m-d H:i:s', time() - 172800);
$baseline = gmdate('Y-m-d H:i:s', time() - 480);
$confirmed = gmdate('Y-m-d H:i:s', time() - 180);
$published = gmdate('Y-m-d H:i:s', time() - 60);
$source = '2001:db8:' . bin2hex(random_bytes(2)) . '::1';
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
};
$subscriber = static fn (int $id, string $address): array|false => $db->fetchRow(
    $sql->select('subscriber')->where('store_id = ?', $id)->where('email = ?', $address)
);
$sends = static fn (string $slug): array => array_values(array_filter(
    $mailer->articles,
    static fn (array $sent): bool => $sent[1] === $email && $sent[2] === $slug
));

$db->beginTransaction();
try {
    $consent->request($store, strtoupper($email), $source);
    $consent->request($store, $email, $source);
    $check(count($mailer->confirmations) === 1, 'Only one confirmation during the resend cooldown');
    $token = $mailer->confirmations[0][2];
    $check($subscriber($store, $email)['confirm_hash'] === hash('sha256', $token), 'Only a confirmation hash is stored');
    $check(!$consent->confirm($other, $token), 'A token must not confirm in another store');
    $check($consent->confirm($store, $token) && !$consent->confirm($store, $token), 'A token is single use');
    $check($subscriber($store, $email)['confirm_hash'] === null, 'Confirmation token is cleared');
    $consent->request($other, $email, $source);
    $second = $mailer->confirmations[1][2];
    $db->update($sql->table('subscriber'), ['confirm_expires' => $old], ['store_id = ?' => $other, 'email = ?' => $email]);
    $check(!$consent->confirm($other, $second), 'Expired tokens do not confirm');

    for ($i = 1; $i <= 12; ++$i) {
        $consent->request($other, "$prefix-$i@example.invalid", $source);
    }
    $check(count($mailer->confirmations) === 13, 'The same source is limited to 12 requests per store and hour');

    $db->update($sql->table('subscriber'), ['confirmed_at' => $confirmed], ['email = ?' => $email, 'store_id = ?' => $store]);
    $db->insertOnDuplicate($sql->table('subscription_state'), ['store_id' => $store, 'since_at' => $baseline], ['since_at']);
    $post = [
        'title' => 'Café and design', 'slug' => "$prefix-public", 'body' => '<p>Field notes</p>',
        'status' => 'published', 'publish_at' => $published, 'store_ids' => [$store],
    ];
    $public = $studio->save($post, 'Subscription test');
    $studio->save(array_replace($post, ['slug' => "$prefix-private", 'group_ids' => [0]]), 'Subscription test');
    $studio->save(array_replace($post, ['slug' => "$prefix-old", 'publish_at' => $old]), 'Subscription test');
    $studio->save(array_replace($post, ['slug' => "$prefix-unlisted", 'noindex' => 1]), 'Subscription test');
    $studio->save(array_replace($post, ['slug' => "$prefix-other", 'store_ids' => [$other]]), 'Subscription test');
    $studio->save(array_replace($post, ['slug' => "$prefix-scheduled", 'publish_at' => '2099-12-01 10:30:00']), 'Subscription test');

    $mailer->preparationFailure = $post['slug'];
    $campaigns->run($store);
    $check(!$sends($post['slug']), 'Preparation failure must precede any handoff');
    $db->update($sql->table('campaign'), ['retry_at' => $old], ['post_id = ?' => $public]);
    $campaigns->run($store);
    $campaigns->run($store);
    $delivered = $sends($post['slug']);
    $check(count($delivered) === 1 && $delivered[0][0] === $store, 'Preparations can retry without a duplicate handoff');
    foreach (['private', 'old', 'unlisted', 'other', 'scheduled'] as $type) {
        $check(!$sends("$prefix-$type"), 'Ineligible article selected for sending: ' . $type);
    }

    $mailer->transportFailure = "$prefix-transport";
    $transportId = $studio->save(array_replace($post, ['slug' => "$prefix-transport"]), 'Subscription test');
    $campaigns->run($store);
    $campaigns->run($store);
    $check(count($sends("$prefix-transport")) === 1, 'An uncertain transport handoff must never be attempted twice');
    $failed = $db->fetchOne($sql->select('campaign', 'failed')->where('post_id = ?', $transportId));
    $check((int)$failed > 0, 'Unconfirmed mail is counted');

    $settings->batch = '1';
    $extra = "$prefix-extra@example.invalid";
    $consent->request($store, $extra, $source);
    $last = end($mailer->confirmations);
    $check($consent->confirm($store, $last[2]), 'Second reader can confirm');
    $db->update($sql->table('subscriber'), ['confirmed_at' => $confirmed], ['email = ?' => $extra, 'store_id = ?' => $store]);
    $batch = "$prefix-batch";
    $studio->save(array_replace($post, ['slug' => $batch]), 'Subscription test');
    $recipients = static fn (): array => array_column(array_filter($mailer->articles,
        static fn (array $sent): bool => $sent[2] === $batch), 1);
    $campaigns->run($store);
    $check($recipients() === [$email], 'Store batch limit must be honored');
    $campaigns->run($store);
    $campaigns->run($store);
    $check($recipients() === [$email, $extra], 'The campaign continues with the next reader only');

    $leaveToken = $delivered[0][3];
    $settings->accept = false;
    $check(!$consent->unsubscribe($other, $leaveToken), 'An unsubscribe link must be scoped to the store');
    $check($consent->unsubscribe($store, $leaveToken), 'Unsubscribe works after subscriptions are disabled');
    $check(!$subscriber($store, $email), 'Unsubscribe removes the address');
} finally {
    $db->rollBack();
}

$check(!$db->fetchOne($sql->select('subscriber', 'id')->where('email LIKE ?', $prefix . '%')),
    'The subscription fixtures were rolled back');
$check(!$db->fetchOne($sql->select('post', 'id')->where('slug LIKE ?', $prefix . '%')),
    'The article fixtures were rolled back');
echo "Verified subscription consent, store isolation and idempotent email campaigns with fake delivery.\n";
