<?php
declare(strict_types=1);

use KramKit\Blog\Model\{Database, Discussion, Settings, Studio};
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\{Bootstrap, ResourceConnection, State};
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Schema\SchemaGeneratorInterface;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\GraphQl\Model\Query\{Context, ContextExtensionFactory};
use Magento\Store\Model\{ScopeInterface, StoreManagerInterface};

if (PHP_SAPI !== 'cli' || !in_array('--local', $argv, true) || !is_file(getcwd() . '/app/bootstrap.php')) {
    exit("Run from the root of a local development store with --local.\n");
}
require getcwd() . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$state = $om->get(State::class);
if ($state->getMode() !== State::MODE_DEVELOPER) {
    throw new RuntimeException('Run this test only on a development store.');
}
$state->setAreaCode('graphql');
$om->configure($om->get(ConfigLoaderInterface::class)->load('graphql'));
$stores = $om->get(StoreManagerInterface::class);
$store = $stores->getDefaultStoreView();
$storeId = (int)$store->getId();
$stores->setCurrentStore($storeId);
$config = $om->get(MutableScopeConfigInterface::class);
$set = static function (string $key, string $value) use ($config, $storeId): void {
    $config->setValue('kramkit_blog/' . $key, $value, ScopeInterface::SCOPE_STORE, $storeId);
};
$set('general/enabled', '1');
$set('general/title', 'Headless test journal');
$set('reading/comments', '1');
$set('reading/engagement', '1');
$om->configure([Settings::class => ['arguments' => ['config' => ['instance' => MutableScopeConfigInterface::class]]]]);

$graphql = $om->get(QueryProcessor::class);
$schema = $om->get(SchemaGeneratorInterface::class)->generate();
$extensionFactory = $om->get(ContextExtensionFactory::class);
$makeContext = static function (int $type, ?int $id = null, bool $isCustomer = false) use ($extensionFactory): Context {
    $extension = $extensionFactory->create();
    $extension->setIsCustomer($isCustomer);
    return new Context($type, $id, $extension);
};
$guest = $makeContext(UserContextInterface::USER_TYPE_GUEST);
$admin = $makeContext(UserContextInterface::USER_TYPE_ADMIN, 1);
$sql = $om->get(Database::class);
$db = $sql->db();
$studio = $om->get(Studio::class);
$discussion = $om->get(Discussion::class);
$customerTable = $om->get(ResourceConnection::class)->getTableName('customer_entity');
$prefix = 'blog-graph-test-' . bin2hex(random_bytes(6));
$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
};
$data = static function (array $response) use ($check): array {
    $check(empty($response['errors']), 'Unexpected GraphQL response: ' . json_encode($response));
    return $response['data'];
};
$error = static function (array $response, string $category, string $message) use ($check): void {
    $check(($response['errors'][0]['extensions']['category'] ?? '') === $category
        && str_contains($response['errors'][0]['message'], $message),
        'Expected GraphQL error ' . $category . ' containing "' . $message . '": ' . json_encode($response));
};
$run = static fn(string $query, Context $context, array $variables = []): array =>
    $graphql->process($schema, $query, $context, $variables);
$vote = static fn(int $id, Context $context): array => $run(
    'mutation Like($id: Int!) { kramKitBlogLikeArticle(article_id: $id) { added like_count } }', $context, ['id' => $id]
);
$send = static fn(int $id, Context $context, ?int $parent = null): array => $run(
    'mutation Comment($input: KramKitBlogCommentInput!) { kramKitBlogSubmitComment(input: $input) { status } }',
    $context, ['input' => ['article_id' => $id, 'name' => 'Renée', 'body' => 'こんにちは 🌎', 'parent_id' => $parent]]
);
$settings = '{ kramKitBlogSettings { enabled title intro url comments_enabled likes_enabled search_enabled } }';
$public = $data($run($settings, $guest))['kramKitBlogSettings'];
$check($public['enabled'] && $public['title'] === 'Headless test journal' && $public['url'] !== ''
    && $public['comments_enabled'] && $public['likes_enabled'], 'Public settings use the current store scope.');
$set('general/enabled', '0');
$public = $data($run($settings, $guest))['kramKitBlogSettings'];
$check(!$public['enabled'] && $public['title'] === '' && $public['url'] === '' && !$public['comments_enabled']
    && !$public['likes_enabled'] && !$public['search_enabled'], 'A disabled storefront hides public settings.');
$set('general/enabled', '1');

$fixture = static function (callable $test, array $details = []) use (
    $db, $store, $storeId, $prefix, $studio, $customerTable, $makeContext
): void {
    $db->beginTransaction();
    try {
        $db->insert($customerTable, [
            'website_id' => (int)$store->getWebsiteId(), 'store_id' => $storeId, 'group_id' => 1,
            'email' => $prefix . '-' . bin2hex(random_bytes(5)) . '@example.com',
            'firstname' => 'Test', 'lastname' => 'Reader'
        ]);
        $customerId = (int)$db->lastInsertId($customerTable);
        $context = $makeContext(UserContextInterface::USER_TYPE_CUSTOMER, $customerId, true);
        $id = $studio->save($details + [
            'title' => "$prefix Guide", 'slug' => "$prefix-guide", 'body' => '<p>Guide</p>',
            'status' => 'published', 'store_ids' => [$storeId], 'allow_comments' => true,
            'publish_at' => '2024-01-01 10:00:00'
        ], 'Test');
        $test($id, $context, $customerId);
    } finally {
        $db->rollBack();
    }
};

$fixture(static function (int $id, Context $context, int $customerId) use (
    $vote, $send, $data, $run, $error, $check, $guest, $admin, $makeContext, $sql, $db, $discussion, $storeId, $studio, $prefix
): void {
    foreach ([$guest, $admin, $makeContext(UserContextInterface::USER_TYPE_CUSTOMER, $customerId)] as $denied) {
        $error($vote($id, $denied), 'graphql-authorization', 'Sign in as a customer');
        $error($send($id, $denied), 'graphql-authorization', 'Sign in as a customer');
    }
    $original = $data($vote($id, $context))['kramKitBlogLikeArticle'];
    $newContext = $makeContext(UserContextInterface::USER_TYPE_CUSTOMER, $customerId, true);
    $repeat = $data($vote($id, $newContext))['kramKitBlogLikeArticle'];
    $check($original === ['added' => true, 'like_count' => 1] && $repeat === ['added' => false, 'like_count' => 1],
        'A repeated like with a different context must be idempotent.');

    $receipt = $data($send($id, $context))['kramKitBlogSubmitComment'];
    $comments = $sql->select('comment')->where('post_id = ?', $id);
    $parent = $db->fetchRow($comments);
    $check($receipt['status'] === 'PENDING' && $parent['status'] === 'pending' && $parent['name'] === 'Renée'
        && $parent['body'] === 'こんにちは 🌎' && (int)$parent['store_id'] === $storeId,
        'Submitted UTF-8 comments must begin in the moderation queue for this store.');
    $read = '{ kramKitBlogArticle(id: ' . $id . ') { comments { total_count items { id } } } }';
    $check($data($run($read, $guest))['kramKitBlogArticle']['comments']['total_count'] === 0,
        'A pending comment must remain invisible in the storefront.');

    $discussion->moderate((int)$parent['id'], 'approved');
    $db->update($sql->table('customer_comment_rate'), ['submitted_at' => '2000-01-01 00:00:00'],
        ['customer_id = ?' => $customerId]);
    $data($send($id, $context, (int)$parent['id']));
    $reply = $db->fetchRow((clone $comments)->where('parent_id = ?', (int)$parent['id']));
    $check($reply['status'] === 'pending' && $data($run($read, $guest))['kramKitBlogArticle']['comments']['total_count'] === 1,
        'A reply to a public comment must await moderation.');

    $other = $studio->save(['title' => "$prefix Other guide", 'body' => '<p>Another guide</p>',
        'status' => 'published', 'store_ids' => [$storeId], 'allow_comments' => true], 'Test');
    $error($send($other, $newContext), 'graphql-input', 'Please wait 30 seconds between comments');
    $check(count($db->fetchAll($comments)) === 2
        && !$db->fetchOne($sql->select('comment', 'id')->where('post_id = ?', $other)),
        'The cooldown applies across articles and GraphQL contexts.');
});

$unavailable = [
    ['status' => 'draft'],
    ['group_ids' => [0]],
    ['publish_at' => '2099-01-01 00:00:00'],
    ['expire_at' => '2024-01-02 00:00:00']
];
foreach ($stores->getStores() as $alternate) {
    if ((int)$alternate->getId() !== $storeId) {
        $unavailable[] = ['store_ids' => [(int)$alternate->getId()]];
        break;
    }
}
foreach ($unavailable as $details) {
    $fixture(static function (int $id, Context $context) use ($vote, $error): void {
        $error($vote($id, $context), 'graphql-no-such-entity', 'This blog article is unavailable');
    }, $details);
}
$fixture(static function (int $id, Context $context) use ($send, $error): void {
    $error($send($id, $context), 'graphql-input', 'Comments are closed');
}, ['allow_comments' => false]);

$set('reading/engagement', '0');
$fixture(static function (int $id, Context $context) use ($vote, $error): void {
    $error($vote($id, $context), 'graphql-input', 'Likes are unavailable');
});
$set('reading/engagement', '1');
$set('reading/comments', '0');
$fixture(static function (int $id, Context $context) use ($send, $error): void {
    $error($send($id, $context), 'graphql-input', 'Comments are closed');
});
$set('reading/comments', '1');

$fixture(static function (int $id, Context $context) use ($discussion, $sql, $db, $storeId, $send, $error): void {
    $discussion->submit($id, $storeId, 0, 'Reader', 'Root comment.');
    $parent = (int)$db->lastInsertId($sql->table('comment'));
    $discussion->moderate($parent, 'approved');
    $discussion->reply($parent, 'Reader', 'Reply.');
    $reply = (int)$db->lastInsertId($sql->table('comment'));
    $discussion->moderate($parent, 'rejected');
    $error($send($id, $context, $reply), 'graphql-input', 'Select a published comment');
});
$check($studio->count(['q' => $prefix]) === 0
    && !$db->fetchOne($db->select()->from($customerTable, 'entity_id')->where('email LIKE ?', $prefix . '%')),
    'GraphQL fixture cleanup.');
echo "$checks GraphQL action integration checks passed. Test records rolled back.\n";
