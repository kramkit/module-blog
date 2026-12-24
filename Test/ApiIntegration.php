<?php
declare(strict_types=1);

use KramKit\Blog\Api\{ArticleManagementInterface, CommentManagementInterface, TermManagementInterface};
use KramKit\Blog\Model\{Database, Discussion, Settings, Studio};
use KramKit\Blog\Model\Api\Access;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\{Bootstrap, State};
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Schema\SchemaGeneratorInterface;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\Webapi\{Exception, ServiceInputProcessor, ServiceOutputProcessor};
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
$storeManager = $om->get(StoreManagerInterface::class);
$stores = array_keys($storeManager->getStores());
$store = (int)$stores[0];
$storeManager->setCurrentStore($store);
$config = $om->get(MutableScopeConfigInterface::class);
foreach ($stores as $storeId) {
    $config->setValue('kramkit_blog/general/enabled', '1', ScopeInterface::SCOPE_STORE, $storeId);
    $config->setValue('kramkit_blog/reading/comments', '1', ScopeInterface::SCOPE_STORE, $storeId);
}
$om->configure([Settings::class => ['arguments' => ['config' => ['instance' => MutableScopeConfigInterface::class]]]]);
$authorization = new class implements AuthorizationInterface {
    public array $allowed = ['studio', 'publish', 'delete', 'terms', 'moderate'];

    public function isAllowed($resource, $privilege = null)
    {
        return in_array(substr($resource, strlen('KramKit_Blog::')), $this->allowed, true);
    }
};
$user = new class implements UserContextInterface {
    public int $type = self::USER_TYPE_ADMIN;

    public function getUserId()
    {
        return 42;
    }

    public function getUserType()
    {
        return $this->type;
    }
};
$access = new Access($authorization, $user);
$articles = $om->create(ArticleManagementInterface::class, ['access' => $access]);
$terms = $om->create(TermManagementInterface::class, ['access' => $access]);
$comments = $om->create(CommentManagementInterface::class, ['access' => $access]);
$discussion = $om->get(Discussion::class);
$studio = $om->get(Studio::class);
$sql = $om->get(Database::class);
$db = $sql->db();
$input = $om->get(ServiceInputProcessor::class);
$output = $om->get(ServiceOutputProcessor::class);
$schema = $om->get(SchemaGeneratorInterface::class)->generate();
$context = new Context(UserContextInterface::USER_TYPE_GUEST, null, $om->get(ContextExtensionFactory::class)->create());
$graphql = $om->get(QueryProcessor::class);
$prefix = 'blog-api-test-' . bin2hex(random_bytes(6));
$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
};
$expectStatus = static function (int $status, callable $work) use ($check): void {
    try {
        $work();
    } catch (Exception $exception) {
        $check($exception->getHttpCode() === $status, 'Unexpected API HTTP status: ' . $exception->getHttpCode());
        return;
    }
    $check(false, 'Expected API HTTP status ' . $status);
};

$db->beginTransaction();
try {
    [$category] = $input->process(TermManagementInterface::class, 'createTerm', [
        'term' => ['kind' => 'category', 'name' => "$prefix Café", 'slug' => "$prefix-category", 'store_ids' => [$store]]
    ]);
    $term = $terms->createTerm($category);
    $termId = $term->getId();
    $check($termId > 0 && $terms->listTerms(1, 100, 'category')->getTotalCount() > 0, 'REST taxonomy creation');
    [$article] = $input->process(ArticleManagementInterface::class, 'createArticle', ['article' => [
        'title' => "$prefix Café", 'slug' => $prefix, 'translation_key' => $prefix, 'store_ids' => [$store],
        'body' => '<h2>A good cup</h2><p>Choose tea or coffee 🌎.</p>', 'status' => 'published',
        'categories' => [$termId], 'allow_comments' => true, 'publish_at' => '2024-01-01 10:00:00'
    ]]);
    $saved = $articles->createArticle($article);
    $id = $saved->getId();
    $record = $output->process($saved, ArticleManagementInterface::class, 'createArticle');
    $check($record['categories'] === [$termId] && $record['version'] === 1 && $record['translation_key'] === $prefix,
        'REST DTO serialization');
    [$ignored, $update] = $input->process(ArticleManagementInterface::class, 'updateArticle', [
        'id' => $id, 'article' => ['version' => 1, 'slug' => "$prefix-new"]
    ]);
    $updated = $articles->updateArticle($id, $update);
    $check($updated->getVersion() === 2 && $updated->getCategories() === [$termId], 'REST partial update');
    $check($articles->listRevisions($id)[0]->getVersion() === 2, 'REST revision history');
    $check($articles->getRevision($id, 1)->getSlug() === $prefix, 'REST revision snapshot');
    $check($articles->listArticles(1, 25, 'live', $prefix)->getTotalCount() === 1, 'REST list filters');

    $private = $studio->save(['title' => "$prefix Restricted", 'body' => '<p>Private</p>',
        'status' => 'published', 'group_ids' => [1], 'store_ids' => [$store]], 'Test');
    $draft = $studio->save(['title' => "$prefix Draft", 'body' => '<p>Draft</p>'], 'Test');
    $discussion->submit($id, $store, 0, 'Reader', 'Approved test.');
    $discussion->submit($id, $store, 0, 'Reader', 'Pending test.');
    $comment = $comments->listComments(1, 100, 'pending', $id, $store)->getItems()[1];
    $check($comments->moderateComment($comment->getId(), 'approved')->getStatus() === 'approved', 'REST moderation');

    $query = <<<'GRAPHQL'
    query VerifyBlog($slug: String!, $term: Int!, $private: Int!, $draft: Int!) {
      detail: kramKitBlogArticle(slug: $slug) {
        id
        slug
        headings { id text }
        comments { total_count items { name body } }
      }
      listing: kramKitBlog(term_id: $term, archive_month: "2024-01", page_size: 1) {
        total_count
        page_info { current_page page_size total_pages }
        items { id }
      }
      full: kramKitBlog(term_id: $term, page_size: 1) {
        items { alias: body_html reading_minutes canonical_url }
      }
      countOnly: kramKitBlog(term_id: $term) { total_count }
      terms: kramKitBlogTerms(kind: CATEGORY) { items { id } }
      private: kramKitBlogArticle(id: $private) { id }
      draft: kramKitBlogArticle(id: $draft) { id }
    }
    GRAPHQL;
    $variables = ['slug' => $prefix, 'term' => $termId, 'private' => $private, 'draft' => $draft];
    $response = $graphql->process($schema, $query, $context, $variables);
    $check(empty($response['errors']), 'GraphQL execution: ' . json_encode($response['errors'] ?? []));
    $result = $response['data'];
    $check($result['detail']['id'] === $id && $result['detail']['slug'] === "$prefix-new", 'Scoped GraphQL slug alias');
    $check($result['detail']['headings'][0]['text'] === 'A good cup', 'GraphQL outline');
    $check($result['detail']['comments']['total_count'] === 1
        && $result['detail']['comments']['items'][0]['body'] === 'Approved test.', 'GraphQL approved discussion');
    $check($result['listing']['items'][0]['id'] === $id && $result['listing']['page_info']['total_pages'] === 1,
        'GraphQL term and archive filters');
    $check(str_contains($result['full']['items'][0]['alias'], 'A good cup')
        && $result['countOnly']['total_count'] === 1, 'GraphQL body and count projections');
    $check($result['private'] === null && $result['draft'] === null, 'GraphQL private and draft isolation');
    if (isset($stores[1])) {
        $storeManager->setCurrentStore((int)$stores[1]);
        $elsewhere = $graphql->process($schema, $query, $context, $variables)['data'];
        $check($elsewhere['detail'] === null && $elsewhere['listing']['total_count'] === 0, 'GraphQL store isolation');
        $storeManager->setCurrentStore($store);
    }

    $lead = $studio->save(['title' => "$prefix Introduction", 'body' => '<p>' . str_repeat('Trail map. ', 360) . '</p>',
        'status' => 'published', 'store_ids' => [$store]], 'Test');
    $pathQuery = <<<'GRAPHQL'
    query ReadingPath($ids: [Int!]!) {
      route: kramKitBlogReadingPath(article_ids: $ids) {
        total_count total_minutes
        steps { position starts_at_minute reading_minutes article { id title url } }
      }
      kramKitBlogSettings { edition: design { key label cover cards } }
    }
    GRAPHQL;
    $pathArgs = ['ids' => [$private, $lead, $draft, $id, 2147483647]];
    $response = $graphql->process($schema, $pathQuery, $context, $pathArgs);
    $check(empty($response['errors']), 'Reading path query: ' . json_encode($response['errors'] ?? []));
    $path = $response['data']['route'];
    $check($path['total_count'] === 2 && array_column(array_column($path['steps'], 'article'), 'id') === [$lead, $id],
        'Visible path order');
    $duration = $path['steps'][0]['reading_minutes'];
    $check($duration > 1 && $path['total_minutes'] === $duration + 1
        && array_column($path['steps'], 'position') === [1, 2]
        && array_column($path['steps'], 'starts_at_minute') === [0, $duration], 'Path timing after visibility filters');
    $edition = $response['data']['kramKitBlogSettings']['edition'];
    $design = \KramKit\Blog\Model\Designs::resolve($config->getValue('kramkit_blog/general/layout', ScopeInterface::SCOPE_STORE, $store) ?: 'journal');
    $check($edition['key'] === $design['key'] && $edition['cards'] === $design['cards']
        && $edition['cover'] === $design['cover'] && $edition['label'] !== '', 'Storefront design metadata');
    foreach ([[], [$id, $id], [0], range(1, 13)] as $invalid) {
        $error = $graphql->process($schema, $pathQuery, $context, ['ids' => $invalid]);
        $check(($error['errors'][0]['extensions']['category'] ?? '') === 'graphql-input', 'Invalid reading path rejected');
    }
    if (isset($stores[1])) {
        $storeManager->setCurrentStore((int)$stores[1]);
        $emptyPath = $graphql->process($schema, $pathQuery, $context, $pathArgs)['data']['route'];
        $check($emptyPath === ['total_count' => 0, 'total_minutes' => 0, 'steps' => []], 'Reading path store isolation');
        $storeManager->setCurrentStore($store);
    }

    $restored = $articles->restoreRevision($id, 1, 2);
    $check($restored->getVersion() === 3 && $restored->getSlug() === $prefix, 'REST restore writes a new revision');
    $user->type = UserContextInterface::USER_TYPE_CUSTOMER;
    $expectStatus(403, static fn() => $articles->getArticle($id));
    $user->type = UserContextInterface::USER_TYPE_ADMIN;
    $expectStatus(409, static fn() => $articles->updateArticle($id, $update));
} finally {
    $db->rollBack();
}

// An expected write rejection marks the surrounding Magento transaction for rollback.
$db->beginTransaction();
try {
    $authorization->allowed = ['studio'];
    $expectStatus(403, static fn() => $articles->createArticle($article));
    $user->type = UserContextInterface::USER_TYPE_GUEST;
    $expectStatus(403, static fn() => $comments->listComments());
} finally {
    $db->rollBack();
}
$check($studio->count(['q' => $prefix]) === 0, 'API fixture cleanup');
echo "$checks API integration checks passed. Test records rolled back.\n";
